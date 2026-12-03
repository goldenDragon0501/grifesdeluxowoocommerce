"""Shared definitions for the local catalog AI (all models run on this machine's CPU; nothing is sent out)."""
import csv, os, re, json

ROOT = r"C:\devstack\catalog"
IMAGES = os.path.join(ROOT, "raw", "images")
REPORTS = os.path.join(ROOT, "reports")
MODELS = r"C:\devstack\ai\models"
os.environ.setdefault("HF_HOME", os.path.join(MODELS, "hf"))
os.environ.setdefault("TORCH_HOME", os.path.join(MODELS, "torch"))
os.environ.setdefault("OPENCLIP_CACHE_DIR", os.path.join(MODELS, "open_clip"))
os.environ.setdefault("HF_HUB_OFFLINE", "1")  # models are cached locally: no network calls at all

# Category -> English prompt variants (CLIP-style models understand English best); labels stay PT-BR.
CATEGORIES = {
    "Bolsas": ["a handbag", "a leather handbag", "a shoulder bag", "a tote bag", "a crossbody bag", "a backpack",
               "a clutch bag", "a designer purse", "a quilted bag with a chain strap", "a travel duffel bag"],
    "Óculos": ["sunglasses", "a pair of sunglasses with a case", "eyeglasses", "ski goggles", "designer sunglasses on a table"],
    "Sapatos": ["shoes", "high heels", "sneakers", "loafers", "sandals", "boots", "ballet flats", "slippers", "mules",
                "a pair of designer shoes"],
    "Jaquetas": ["a jacket", "a puffer jacket", "a down vest", "a winter coat", "a leather jacket", "a ski jacket"],
    "Roupas": ["a tracksuit", "a sweater", "a hoodie", "pants", "a dress", "a t-shirt", "a two-piece outfit", "a cardigan"],
    "Outros acessórios": ["leather gloves", "a scarf", "a belt", "a wallet", "jewelry", "a watch", "a hat", "a keychain",
                          "a card holder", "a necklace", "earrings"],
}
CATEGORY_TEMPLATES = ["a photo of {}.", "a product photo of {}.", "{} for sale in a luxury store."]
NOT_IDENTIFIED = "Não identificado"

BRANDS = ["Gucci", "Louis Vuitton", "Prada", "Hermès", "Chanel", "Tiffany & Co.", "Dior", "Saint Laurent", "Burberry",
          "Moncler", "Fendi", "Balenciaga", "Bottega Veneta", "Celine", "Miu Miu", "Loewe", "Valentino", "Goyard",
          "Versace", "Givenchy"]
BRAND_TEMPLATES = ["a {} product with the {} logo.", "a photo of a {} luxury item.", "the {} logo."]


def load_manifest():
    rows = list(csv.DictReader(open(os.path.join(REPORTS, "manifest.csv"), encoding="utf-8-sig")))
    latest = {}
    for r in rows:
        latest[r["item_key"]] = r
    by_file = {}
    for r in latest.values():
        if r["status"] == "ok" and r["stored_filename"]:
            by_file[r["stored_filename"]] = r
    return by_file


def load_ocr():
    p = os.path.join(REPORTS, "ocr.csv")
    if not os.path.exists(p):
        return {}
    return {r["file"]: r for r in csv.DictReader(open(p, encoding="utf-8-sig"))}


def post_id(filename):
    m = re.match(r"(\d{8}-\d{4})_", filename)
    return m.group(1) if m else ""


def save_json(name, obj):
    with open(os.path.join(REPORTS, name), "w", encoding="utf-8") as f:
        json.dump(obj, f, ensure_ascii=False, indent=2)
