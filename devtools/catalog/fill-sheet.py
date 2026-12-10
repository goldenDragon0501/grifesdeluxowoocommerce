"""Build a PT-BR fill-in spreadsheet (.xlsx) for the client from a bag selection JSON.

Usage:
  C:/devstack/ai/python/python.exe -I devtools/catalog/fill-sheet.py <products_xx.json> <out.xlsx> \
      --brand "Saint Laurent" --sku-prefix BO-YS --live-snapshot <catalog.json> --live-cat 26

Local only. Reads the selection JSON and cover photos from disk, embeds small thumbnails,
and leaves every commercial field (name, prices, stock, packaging) for the client to fill.
Nothing is sent anywhere and no product is created.
"""
import argparse
import io
import json
import os
import re
import sys
import unicodedata

from openpyxl import Workbook
from openpyxl.drawing.image import Image as XLImage
from openpyxl.styles import Alignment, Border, Font, PatternFill, Side
from openpyxl.utils import get_column_letter
from openpyxl.worksheet.datavalidation import DataValidation
from PIL import Image

GREEN = "1F3D2B"
GOLD = "C8A96A"
FILL_CLIENT = PatternFill("solid", fgColor="FFF8E1")   # columns the client fills
FILL_DONE = PatternFill("solid", fgColor="EEF3EF")     # already prepared
THIN = Side(style="thin", color="D0D0D0")
BORDER = Border(left=THIN, right=THIN, top=THIN, bottom=THIN)

COLUMNS = [
    # (header, width, client_fills)
    ("Nº", 5, False),
    ("Foto", 17, False),
    ("Código (SKU)", 12, False),
    ("Título do fornecedor", 24, False),
    ("Medidas da bolsa (L × A × P, cm)", 16, False),
    ("Aviso", 26, False),
    ("Vender esta bolsa? (Sim/Não)", 13, True),
    ("Produto original ou revenda autorizada? (Sim/Não)", 17, True),
    ("Nome do modelo", 22, True),
    ("Cor", 14, True),
    ("Material", 16, True),
    ("Preço normal (R$)", 12, True),
    ("Preço promocional (R$)", 13, True),
    ("Estoque (quantidade)", 11, True),
    ("Medidas da embalagem (L × A × P, cm)", 16, True),
    ("Peso com embalagem (kg)", 11, True),
    ("O que acompanha (caixa, dust bag, alça…)", 20, True),
    ("Observações", 24, True),
]


def clean_title(t):
    t = unicodedata.normalize("NFKC", t or "")   # 𝐣𝐚𝐦𝐢𝐞 -> jamie
    t = t.replace("_", " ").replace("YSL", "")
    t = re.sub(r"([A-Za-z])(\d)", r"\1 \2", t).strip()   # Jamie4.3 -> Jamie 4.3
    return " ".join(w.capitalize() if w.islower() else w for w in t.split())


def fmt_size(p):
    d = p.get("dimensions") or {}
    if not d:
        return "—"
    n = lambda v: ("%g" % v).replace(".", ",")
    return f"{n(d['width'])} × {n(d['height'])} × {n(d['depth'])}"


def live_names(path, cat):
    if not path:
        return []
    raw = open(path, "rb").read().decode("utf-8-sig")
    out = []
    for p in json.loads(raw):
        if str(cat) in (p.get("categories") or "").split(","):
            out.append((p["id"], p["name"]))
    return out


def thumb(path, px=110):
    im = Image.open(path)
    im = im.convert("RGB")
    im.thumbnail((px, px))
    buf = io.BytesIO()
    im.save(buf, "JPEG", quality=80)
    buf.seek(0)
    x = XLImage(buf)
    return x


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("src")
    ap.add_argument("out")
    ap.add_argument("--brand", required=True)
    ap.add_argument("--sku-prefix", required=True)
    ap.add_argument("--live-snapshot")
    ap.add_argument("--live-cat")
    ap.add_argument("--default-weight", type=float, default=1.0)
    a = ap.parse_args()

    base = os.path.dirname(os.path.abspath(a.src))
    data = json.load(open(a.src, encoding="utf-8"))
    products = data["products"]
    live = live_names(a.live_snapshot, a.live_cat)

    wb = Workbook()
    ws = wb.active
    ws.title = "Bolsas"

    ws.append([c[0] for c in COLUMNS])
    for i, (h, w, client) in enumerate(COLUMNS, 1):
        cell = ws.cell(row=1, column=i)
        cell.font = Font(bold=True, color="FFFFFF" if not client else GREEN, size=10)
        cell.fill = PatternFill("solid", fgColor=GREEN if not client else GOLD)
        cell.alignment = Alignment(wrap_text=True, vertical="center", horizontal="center")
        cell.border = BORDER
        ws.column_dimensions[get_column_letter(i)].width = w
    ws.row_dimensions[1].height = 58

    yes_no = DataValidation(type="list", formula1='"Sim,Não"', allow_blank=True)
    ws.add_data_validation(yes_no)

    for idx, p in enumerate(products, 2):
        n = p["number"]
        title = clean_title(p["title"])
        warn = []
        if not p.get("dimensions"):
            warn.append("Fornecedor não informou medidas")
        if p.get("photo_count", 0) < 4:
            warn.append(f"Só {p['photo_count']} fotos")
        tl = title.lower()
        for lid, lname in live:
            key = [w for w in tl.split() if len(w) > 3 and w not in ("bag", "crossbody", "tote", "large", "mini", "medium", "new")]
            if any(k.replace("4.3", "") and k in lname.lower() for k in key):
                warn.append(f"Talvez já esteja no site: #{lid} {lname}")
        row = [n, "", f"{a.sku_prefix}-{n:03d}", f"{a.brand} — {title}", fmt_size(p),
               "; ".join(warn), "", "", "", "", "", "", "", "", "", a.default_weight, "", ""]
        ws.append(row)
        ws.row_dimensions[idx].height = 88
        for c, (_, _, client) in enumerate(COLUMNS, 1):
            cell = ws.cell(row=idx, column=c)
            cell.alignment = Alignment(wrap_text=True, vertical="center",
                                       horizontal="center" if c in (1, 3, 5, 7, 8, 12, 13, 14, 16) else "left")
            cell.border = BORDER
            cell.fill = FILL_CLIENT if client else FILL_DONE
            cell.font = Font(size=10, color="9A3412" if c == 6 else "1A1A1A")
        for col in ("L", "M"):
            ws[f"{col}{idx}"].number_format = '"R$" #,##0.00'
        yes_no.add(f"G{idx}")
        yes_no.add(f"H{idx}")
        cover = os.path.join(base, p["cover_photo"])
        if os.path.isfile(cover):
            img = thumb(cover)
            ws.add_image(img, f"B{idx}")

    ws.freeze_panes = "C2"

    # Instructions sheet
    hs = wb.create_sheet("Como preencher", 0)
    lines = [
        ("Cadastro de bolsas — " + a.brand, True),
        ("", False),
        ("Preencha apenas as colunas DOURADAS. As colunas verdes já foram preparadas por nós.", False),
        ("", False),
        ("1. Vender esta bolsa?  Sim = entra no site;  Não = fica de fora.", False),
        ("2. Produto original ou revenda autorizada?  Precisamos desta confirmação para publicar com o nome da marca.", False),
        ("3. Nome do modelo e cor  (ex.: Jamie 4.3, Preto). Nós escrevemos o título final e a descrição.", False),
        ("4. Preços em reais. Promocional pode ficar vazio se não houver promoção.", False),
        ("5. Estoque: quantas unidades você tem para pronta entrega.", False),
        ("6. Medidas e peso da EMBALAGEM pronta para envio (usadas no cálculo do frete). Peso padrão 1 kg — altere se for diferente.", False),
        ("7. Use Observações para qualquer correção ou dúvida.", False),
        ("", False),
        ("Os produtos serão cadastrados primeiro como RASCUNHO. Nada aparece no site antes da sua aprovação.", True),
    ]
    hs.column_dimensions["A"].width = 120
    for r, (t, bold) in enumerate(lines, 1):
        c = hs.cell(row=r, column=1, value=t)
        c.font = Font(bold=bold, size=14 if r == 1 else 11, color=GREEN if bold else "1A1A1A")
        c.alignment = Alignment(wrap_text=True)

    wb.active = 1
    wb.save(a.out)
    print(f"ok: {len(products)} products -> {a.out}")


if __name__ == "__main__":
    sys.exit(main())
