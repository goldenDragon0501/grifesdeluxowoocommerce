"""Yupoo photo-catalog adapter (public pages only).

Structure (verified 2026-12-10):
  /photos/<owner>/categories                     category menu (showheader__link / showheader__child_link)
  /photos/<owner>/categories/<id>[?isSubCate=true]&page=N
                                                 album cards (a.album__main title=... href=/albums/<id>),
                                                 'N / M' pagination span
  /photos/<owner>/albums/<id>?uid=1[&page=N]     album: title, subtitle text, every photo as
                                                 <img data-origin-src=original data-width data-height alt=name>
  photo.yupoo.com/<owner>/<hash>/<file>          originals; served when the album page is the Referer,
                                                 as in a normal browser visit.
Albums behind an access code are recorded as inaccessible; the code is never guessed or bypassed.
"""
import html, re
from urllib.parse import urljoin

from .base import Category, ImageRef, Listing, Page, ProductDetail, SupplierAdapter
from ..net import FetchError

ATTR_RE = re.compile(r'([\w:-]+)\s*=\s*"([^"]*)"')
PAGES_RE = re.compile(r'pagination-span">\s*(\d+)\s*/\s*(\d+)')


def attrs(tag):
    return {k: html.unescape(v) for k, v in ATTR_RE.findall(tag)}


def strip_tags(s):
    s = re.sub(r"<br\s*/?>|</p>|</div>", "\n", s, flags=re.I)
    s = re.sub(r"<[^>]+>", " ", s)
    s = html.unescape(s)
    return "\n".join(" ".join(line.split()) for line in s.splitlines() if line.strip())


def page_total(text):
    m = PAGES_RE.search(text)
    if m:
        return int(m.group(2))
    nums = [int(n) for n in re.findall(r'[?&](?:amp;)?page(?:&#x3D;|=)(\d+)', text)]
    return max(nums) if nums else 1


class YupooAdapter(SupplierAdapter):
    type_name = "yupoo"

    def __init__(self, key, conf, ctx):
        super().__init__(key, conf, ctx)
        self.owner = conf["owner"]
        self.base = conf.get("base_url", "https://x.yupoo.com").rstrip("/")

    def _get(self, url, referer=None):
        r = self.client.get(url, referer=referer)
        r.encoding = "utf-8"
        return r.text

    def _abs(self, href):
        return urljoin(self.base + "/", html.unescape(href))

    # ---- categories ------------------------------------------------------------------------------------
    def categories(self):
        text = self._get(f"{self.base}/photos/{self.owner}/categories")
        cats, seen, parent = [], set(), None
        for m in re.finditer(r'<a class="showheader__(child_)?link" href="([^"]+)"[^>]*>(.*?)</a>', text, re.S):
            child, href, name = bool(m.group(1)), html.unescape(m.group(2)), strip_tags(m.group(3)).replace("\n", " ")
            cm = re.search(r"/categories/(\d+)", href)
            if not cm:
                continue
            cid = cm.group(1)
            if not child:
                parent = cid
            if cid in seen:
                continue
            seen.add(cid)
            cats.append(Category(cid, name or f"category {cid}", parent if child else None, self._abs(href)))
        if not cats:
            raise FetchError("no categories found (page layout changed?)")
        return cats

    def category(self, cid, name=""):
        return Category(str(cid), name or f"category {cid}", None,
                        f"{self.base}/photos/{self.owner}/categories/{cid}")

    # ---- catalog pages ---------------------------------------------------------------------------------
    def _page_url(self, cat, n):
        sub = "isSubCate=true" if cat.parent_id or "isSubCate=true" in cat.url else ""
        base = f"{self.base}/photos/{self.owner}/categories/{cat.id}"
        q = "&".join(x for x in (sub, f"page={n}" if n > 1 else "") if x)
        return f"{base}?{q}" if q else base

    def parse_listings(self, text, cat_name, page_url):
        out, seen = [], set()
        anchors = list(re.finditer(r'<a\b[^>]*href="(/photos/[^"/]+/albums/(\d+)[^"]*)"[^>]*>', text))
        for i, m in enumerate(anchors):
            aid = m.group(2)
            if aid in seen:
                continue
            seen.add(aid)
            a = attrs(m.group(0))
            end = anchors[i + 1].start() if i + 1 < len(anchors) else m.end() + 3000
            block = text[m.end():end]
            title = a.get("title", "")
            if not title:
                tm = re.search(r'album3?__title">([^<]*)', block)
                title = html.unescape(tm.group(1)).strip() if tm else ""
            cm = re.search(r'(?:data-src|src)="(https?://photo\.yupoo\.com/[^"]+)"', block)
            nm = re.search(r'album__photonumber">\s*(\d+)', block)
            out.append(Listing(
                ext_id=aid,
                url=f"{self.base}/photos/{self.owner}/albums/{aid}?uid=1",
                title=title,
                cover_url=html.unescape(cm.group(1)) if cm else None,
                cover_referer=page_url,
                photo_count=int(nm.group(1)) if nm else None,
                category_name=cat_name,
            ))
        return out

    def iter_pages(self, category, start_page=1):
        n, total = start_page, None
        while True:
            url = self._page_url(category, n)
            text = self._get(url, referer=f"{self.base}/photos/{self.owner}/categories")
            total = page_total(text)
            if n == start_page and category.name.startswith("category "):  # hidden category: name from the page
                tm = re.search(r"<title>([^<|]+)", text)
                if tm and tm.group(1).strip():
                    category.name = html.unescape(tm.group(1)).strip()
            listings = self.parse_listings(text, category.name, url)
            yield Page(n, total, listings, url)
            if n >= total or not listings:
                return
            n += 1

    # ---- album detail --------------------------------------------------------------------------------
    def product(self, listing):
        url = listing.url
        text = self._get(url, referer=listing.cover_referer)
        if "showalbum__children" not in text and "passwordmodal" in text and "gallerytitle" not in text:
            return ProductDetail(listing.ext_id, url, listing.title, accessible=False,
                                 note="album requires an access code; not opened")
        tm = re.search(r'class="showalbumheader__gallerytitle"[^>]*>(.*?)</span>', text, re.S) or \
             re.search(r'data-name="([^"]*)"', text)
        title = strip_tags(tm.group(1)).replace("\n", " ") if tm else listing.title
        dm = re.search(r'showalbumheader__gallerysubtitle[^"]*">(.*?)</div>', text, re.S)
        desc = strip_tags(dm.group(1)) if dm else ""
        detail = ProductDetail(listing.ext_id, url, title or listing.title, desc)
        seen = set()
        pages = page_total(text.split("showalbum__parent", 1)[-1]) if "showalbum__parent" in text else 1
        n = 1
        while True:
            for tag in re.findall(r"<img\b[^>]*data-origin-src=\"[^\"]+\"[^>]*>", text):
                a = attrs(tag)
                src = a.get("data-origin-src", "")
                if not src or src in seen:
                    continue
                seen.add(src)
                src = urljoin("https:", src) if src.startswith("//") else src
                kind = "video" if a.get("data-type") == "video" or a.get("data-videoformats") else "photo"
                ref = ImageRef(src, a.get("alt", ""), kind, _int(a.get("data-width")), _int(a.get("data-height")),
                               referer=url)
                (detail.videos if kind == "video" else detail.images).append(ref)
            if n >= pages:
                break
            n += 1
            text = self._get(f"{url}&page={n}", referer=url)
        if not detail.images and "passwordmodal" in text and "data-origin-src" not in text:
            detail.accessible = False
            detail.note = "no photos visible (access code or removed album)"
        return detail


def _int(v):
    try:
        return int(v)
    except (TypeError, ValueError):
        return None
