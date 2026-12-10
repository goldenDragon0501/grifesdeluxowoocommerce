"""The contract every supplier adapter implements. The rest of the system (matching, downloading, storage, review)
only talks to this interface, so a new supplier needs one new adapter file and a config entry."""
from dataclasses import dataclass, field
from typing import Iterator, List, Optional


@dataclass
class Category:
    id: str
    name: str
    parent_id: Optional[str] = None
    url: str = ""


@dataclass
class Listing:
    """A product as it appears in a catalog page (before its detail page is opened)."""
    ext_id: str
    url: str
    title: str
    cover_url: Optional[str] = None
    cover_referer: Optional[str] = None
    photo_count: Optional[int] = None
    category_name: str = ""


@dataclass
class ImageRef:
    url: str
    orig_name: str = ""
    kind: str = "photo"  # photo | video
    width: Optional[int] = None
    height: Optional[int] = None
    referer: Optional[str] = None


@dataclass
class ProductDetail:
    ext_id: str
    url: str
    title: str
    description: str = ""
    images: List[ImageRef] = field(default_factory=list)
    videos: List[ImageRef] = field(default_factory=list)
    accessible: bool = True
    note: str = ""


@dataclass
class Page:
    number: int
    total: Optional[int]
    listings: List[Listing]
    url: str = ""


class SupplierAdapter:
    type_name = "base"

    def __init__(self, key, conf, ctx):
        self.key, self.conf, self.ctx = key, conf, ctx
        self.client = ctx.client

    # Catalog structure ------------------------------------------------------------------------------
    def categories(self) -> List[Category]:
        raise NotImplementedError

    def iter_pages(self, category: Category, start_page: int = 1) -> Iterator[Page]:
        """Yield every catalog page of a category, from start_page to the last page."""
        raise NotImplementedError

    # Product detail ---------------------------------------------------------------------------------
    def product(self, listing: Listing) -> ProductDetail:
        raise NotImplementedError

    # Binary content ---------------------------------------------------------------------------------
    def fetch_bytes(self, url, referer=None) -> bytes:
        return self.client.get(url, referer=referer).content

    def download(self, image: ImageRef, dest_path) -> str:
        """Stream the original file to dest_path. Returns the content type."""
        r = self.client.get(image.url, referer=image.referer, stream=True)
        try:
            with open(dest_path, "wb") as f:
                for chunk in r.iter_content(1 << 16):
                    f.write(chunk)
            return r.headers.get("content-type", "")
        finally:
            r.close()
