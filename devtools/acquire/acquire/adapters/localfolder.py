"""Local folder adapter: a directory tree on this PC treated as a supplier catalog (offline source and test bed).

  <path>/<category>/<product folder>/<photos>    -> one product per product folder
  <path>/<category>/<photo>                      -> one single-photo product per loose photo
Photos are copied byte-for-byte (originals untouched).
"""
import os, shutil, mimetypes

from .base import Category, ImageRef, Listing, Page, ProductDetail, SupplierAdapter
from ..criteria import IMG_EXT

VIDEO_EXT = (".mp4", ".mov", ".webm", ".m4v")


class LocalFolderAdapter(SupplierAdapter):
    type_name = "localfolder"

    def __init__(self, key, conf, ctx):
        super().__init__(key, conf, ctx)
        self.root = os.path.abspath(conf["path"])
        if not os.path.isdir(self.root):
            raise SystemExit(f"Supplier '{key}': folder not found: {self.root}")

    def _id(self, path):
        return os.path.relpath(path, self.root).replace("\\", "/")

    def categories(self):
        cats = [Category(".", os.path.basename(self.root) or "root", None, self.root)]
        for d in sorted(os.listdir(self.root)):
            p = os.path.join(self.root, d)
            if os.path.isdir(p):
                cats.append(Category(self._id(p), d, ".", p))
        return cats

    def category(self, cid, name=""):
        p = os.path.join(self.root, cid)
        return Category(cid, name or os.path.basename(p), None, p)

    def iter_pages(self, category, start_page=1):
        p = category.url or os.path.join(self.root, category.id)
        listings = []
        for e in sorted(os.listdir(p)):
            full = os.path.join(p, e)
            if os.path.isdir(full):
                if category.id == ".":
                    continue  # sub-folders of the root are categories of their own
                photos = [f for f in sorted(os.listdir(full)) if f.lower().endswith(IMG_EXT)]
                if photos:
                    listings.append(Listing(self._id(full), full, e, os.path.join(full, photos[0]), None,
                                            len(photos), category.name))
            elif e.lower().endswith(IMG_EXT):
                listings.append(Listing(self._id(full), full, os.path.splitext(e)[0], full, None, 1, category.name))
        yield Page(1, 1, listings, p)

    def product(self, listing):
        d = ProductDetail(listing.ext_id, listing.url, listing.title)
        files = [listing.url] if os.path.isfile(listing.url) else \
            [os.path.join(listing.url, f) for f in sorted(os.listdir(listing.url))]
        for f in files:
            low = f.lower()
            if low.endswith(IMG_EXT):
                d.images.append(ImageRef(f, os.path.basename(f)))
            elif low.endswith(VIDEO_EXT):
                d.videos.append(ImageRef(f, os.path.basename(f), "video"))
        info = os.path.join(listing.url, "description.txt") if os.path.isdir(listing.url) else ""
        if info and os.path.isfile(info):
            d.description = open(info, encoding="utf-8", errors="replace").read().strip()
        return d

    def fetch_bytes(self, url, referer=None):
        with open(url, "rb") as f:
            return f.read()

    def download(self, image, dest_path):
        shutil.copyfile(image.url, dest_path)
        return mimetypes.guess_type(image.url)[0] or ""
