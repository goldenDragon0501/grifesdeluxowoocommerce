"""Search criteria, text normalisation, matching classes and field extraction (nothing is invented: a field is only
filled when its value literally appears in the supplier's text)."""
import json, os, re, unicodedata

TEXT_FIELDS = ["brand", "category", "product_type", "name", "model", "sku", "color", "material", "style"]
CLASSES = ["confirmed", "potential", "uncertain", "no_match", "excluded", "not_evaluated"]
RANK = {"excluded": -1, "no_match": 0, "uncertain": 1, "potential": 2, "confirmed": 3}


def norm(s):
    """Lower-case ASCII text; joins obfuscated brand spellings: 'Gi*ven*chy' -> 'givenchy', 'L*V' -> 'lv'."""
    s = unicodedata.normalize("NFKD", str(s or "")).encode("ascii", "ignore").decode().lower()
    s = re.sub(r"(?<=[a-z0-9])[*\-_.'`’^~](?=[a-z0-9])", "", s)
    s = re.sub(r"[^a-z0-9]+", " ", s)
    return " ".join(s.split())


class Text:
    """A text prepared for term matching."""

    def __init__(self, *parts):
        self.raw = "\n".join(p for p in parts if p)
        self.lower = self.raw.lower()
        self.n = norm(self.raw)
        self.compact = self.n.replace(" ", "")

    def has(self, term):
        t = norm(term)
        if not t:  # non-Latin term (e.g. Chinese): plain substring of the original text
            return bool(term) and str(term).lower() in self.lower
        if re.search(r"(?<![a-z0-9])" + re.escape(t), self.n):
            return True
        tc = t.replace(" ", "")
        return len(tc) >= 5 and tc in self.compact


def as_list(v):
    if v is None or v == "":
        return []
    if isinstance(v, (list, tuple)):
        return [str(x) for x in v if str(x).strip()]
    return [str(v)]


class Criteria:
    """Combination of text criteria (every given field must match; values in a list are alternatives),
    optional any-of keywords, exclusions and reference images."""

    def __init__(self, data, brand_aliases=None):
        self.data = {k: v for k, v in (data or {}).items() if v not in (None, "", [], {})}
        self.aliases = {norm(k): [k] + list(v) for k, v in (brand_aliases or {}).items()}
        self.groups = []  # (label, [alternatives])
        for f in TEXT_FIELDS:
            vals = as_list(self.data.get(f))
            if not vals:
                continue
            if f == "brand":
                vals = [a for v in vals for a in self.aliases.get(norm(v), [v])]
            self.groups.append((f, vals))
        for kw in as_list(self.data.get("keywords")):
            self.groups.append((f"keyword:{kw}", [kw]))
        for k, v in (self.data.get("attributes") or {}).items():
            self.groups.append((f"attr:{k}", as_list(v)))
        any_kw = as_list(self.data.get("any_keywords"))
        if any_kw:
            self.groups.append(("any_keywords", any_kw))
        self.exclude = as_list(self.data.get("exclude"))
        self.reference_images = expand_images(as_list(self.data.get("reference_images")))

    @property
    def has_text(self):
        return bool(self.groups)

    @property
    def has_images(self):
        return bool(self.reference_images)

    def scope_terms(self):
        """Terms that identify relevant supplier categories (brand aliases, category, product type)."""
        terms = []
        for label, vals in self.groups:
            if label in ("brand", "category", "product_type"):
                terms += vals
        return terms

    def text_eval(self, text):
        """-> (class, score, matched labels, missing labels). Class is None when there are no text criteria."""
        if not text.raw.strip():
            return ("not_evaluated" if self.has_text else None), 0.0, [], []
        hits = [t for t in self.exclude if text.has(t)]
        if hits:
            return "excluded", 0.0, [f"exclude:{h}" for h in hits], []
        if not self.groups:
            return None, 0.0, [], []
        matched, missing = [], []
        for label, vals in self.groups:
            (matched if any(text.has(v) for v in vals) else missing).append(label)
        score = len(matched) / len(self.groups)
        if score == 1:
            cls = "confirmed"
        elif score >= 0.5:
            cls = "potential"
        elif matched:
            cls = "uncertain"
        else:
            cls = "no_match"
        return cls, round(score, 3), matched, missing

    def to_json(self):
        d = dict(self.data)
        d["reference_images"] = as_list(self.data.get("reference_images"))
        return d


def image_class(score, th):
    if score is None:
        return None
    if score >= th["confirmed"]:
        return "confirmed"
    if score >= th["potential"]:
        return "potential"
    if score >= th["uncertain"]:
        return "uncertain"
    return "no_match"


def combine(text_cls, img_cls):
    """Merge text and image verdicts. A match score is never an approval; it only orders the review queue."""
    if text_cls == "excluded":
        return "excluded"
    vals = [c for c in (text_cls, img_cls) if c is not None]
    if not vals:
        return "not_evaluated"
    if len(vals) == 1:
        return vals[0]
    if "not_evaluated" in vals:  # one side could not be evaluated: trust the other but never above potential
        other = [c for c in vals if c != "not_evaluated"][0]
        return "potential" if other == "confirmed" else other
    hi, lo = max(RANK[c] for c in vals), min(RANK[c] for c in vals)
    if hi == 3 and lo >= 2:
        return "confirmed"
    if hi >= 2 and lo >= 1:
        return "potential"
    if hi >= 1:
        return "uncertain"
    return "no_match"


IMG_EXT = (".jpg", ".jpeg", ".png", ".webp", ".gif", ".bmp", ".tif", ".tiff", ".avif", ".heic")
REF_EXT = IMG_EXT + (".mp4", ".mov", ".m4v", ".webm")  # reference videos are matched through extracted frames


def expand_images(paths):
    out = []
    for p in paths:
        if os.path.isdir(p):
            for root, _, files in os.walk(p):
                out += [os.path.join(root, f) for f in sorted(files) if f.lower().endswith(REF_EXT)]
        elif os.path.isfile(p):
            out.append(p)
        else:
            raise SystemExit(f"Reference image not found: {p}")
    return out


def load_criteria_file(path):
    with open(path, encoding="utf-8") as f:
        return json.load(f)


# ---- field extraction ----------------------------------------------------------------------------------
NUM = r"\d+(?:[.,]\d+)?"
DIM_RE = re.compile(rf"({NUM}\s*(?:[x×*]|cm\s*[x×*])\s*{NUM}(?:\s*(?:cm\s*)?[x×*]\s*{NUM})?)\s*(cm|mm|in|inch|inches)?", re.I)
PRICE_RE = re.compile(r"((?:R\$|US\$|\$|€|£|¥|￥|USD|EUR|RMB|CNY)\s?\d[\d.,]*|\d[\d.,]*\s?(?:USD|EUR|RMB|CNY|yuan|元))", re.I)
SKU_RE = re.compile(r"(?:\b(?:ref|reference|sku|model|style|art|item|code|no)\b\.?\s*[:#.]?\s*|型号|货号|款号)\s*([A-Z0-9][A-Z0-9\-/]{3,})", re.I)
CODE_RE = re.compile(r"\b([A-Z]{1,3}\d{4,6}[A-Z]?)\b")  # e.g. M46279, AS4561


def detect_brand(text, aliases):
    for canon, al in aliases.items():
        for a in [canon] + list(al):
            if text.has(a):
                return canon
    return None


def extract_fields(title, description, category_name, cfg):
    """Fields present in the supplier text. Missing fields stay None (never guessed)."""
    t = Text(title, description, category_name)
    voc = cfg.get("vocabulary", {})
    found = lambda key: [w for w in voc.get(key, []) if Text(title, description).has(w)] or None
    dims = [m.group(0).strip() for m in DIM_RE.finditer(f"{title}\n{description}")]
    prices = [m.group(0).strip() for m in PRICE_RE.finditer(description or "")]
    skus = [m.group(1) for m in SKU_RE.finditer(f"{title}\n{description}")] or \
           [m.group(1) for m in CODE_RE.finditer(f"{title}\n{description}")]
    return {
        "name": title or None,
        "brand": detect_brand(t, cfg.get("brand_aliases", {})),
        "category": category_name or None,
        "product_type": found("product_type"),
        "model": None,
        "sku": skus[0] if skus else None,
        "description": description or None,
        "color": found("color"),
        "material": found("material"),
        "dimensions": dims or None,
        "variations": None,
        "price": prices[0] if prices else None,
    }
