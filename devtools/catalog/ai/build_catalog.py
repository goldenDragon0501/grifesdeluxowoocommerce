"""Professional catalog V2 - step 4: build the editable product records + all output files (local only).

    C:\\devstack\\ai\\python\\python.exe devtools\\catalog\\ai\\build_catalog.py

Inputs (_work): pilot.json (products + merged duplicates), audit.json (photo clusters), identify.json (local AI:
model candidates, angles, quality, attributes), verify.json (optional: reference comparison), refs.json (optional),
devtools/catalog/research/model-specs.json (published specifications with sources).
Output: C:\\devstack\\catalog\\professional-catalog\\ (layout Brand/Product-ID/...; CSV/JSON reports; WooCommerce
draft CSV) and priority-40/Review/pro-data.js + professional.html (dashboard view).

Rules: nothing is marked verified unless it was read (OCR brand) or confirmed by a person; model, size, colour,
material are PROPOSALS; measurements stay pending until the size variant is confirmed; checklists start
unchecked; commercial approvals start blocked. Supplier photos are COPIED (originals never touched).
"""
import os, sys, json, csv, shutil, time
sys.path.insert(0, os.path.dirname(__file__))
from common import ROOT, IMAGES, load_manifest

HERE = os.path.dirname(__file__)
OUT = os.path.join(ROOT, "professional-catalog"); WORK = os.path.join(OUT, "_work")
REVIEW = os.path.join(ROOT, "priority-40", "Review")
SPECS = json.load(open(os.path.join(HERE, "..", "research", "model-specs.json"), encoding="utf-8"))
EXPORT = json.load(open(os.path.join(ROOT, "priority-40", "exports", "priority40-manual.json"), encoding="utf-8"))["products"]
OLD = {p["id"]: p for p in EXPORT}
pilot = json.load(open(os.path.join(WORK, "pilot.json"), encoding="utf-8"))["products"]
ident = {p["id"]: p for p in json.load(open(os.path.join(WORK, "identify.json"), encoding="utf-8"))["products"]}
audit = json.load(open(os.path.join(WORK, "audit.json"), encoding="utf-8"))
ld = lambda n: json.load(open(os.path.join(WORK, n), encoding="utf-8")) if os.path.exists(os.path.join(WORK, n)) else None
verify, refs = ld("verify.json"), ld("refs.json")
manifest = load_manifest()
NOW = time.strftime("%Y-%m-%dT%H:%M:%S")
BRAND_DIR = {"Gucci": "Gucci", "Louis Vuitton": "Louis-Vuitton", "Prada": "Prada", "Hermès": "Hermes"}

# zero-shot candidate -> model family in model-specs + how to tell the candidates apart (public, well-known traits)
FAMILY_OF = {"Ophidia GG backpack": "Ophidia Backpack", "Dionysus shoulder bag": "Dionysus", "Neverfull tote bag": "Neverfull"}
TRAITS = {
    "Ophidia GG backpack": "lona GG Supreme com listra Web verde-vermelha-verde e ferragem Double G na aba; alças de mochila",
    "GG Emblem shoulder bag": "bolsa de ombro com emblema GG em relevo; sem alças de mochila",
    "Gucci Luce shoulder bag": "bolsa de ombro em couro com ferragem em meia-lua; sem lona GG",
    "Gucci Savoy duffle bag": "bolsa de viagem (duffle) grande em lona GG com duas alças de mão",
    "Attache shoulder bag": "formato meia-lua com fecho de gancho G; alça de ombro",
    "Dionysus shoulder bag": "aba com fecho de cabeça de tigre (dois tigres) e alça de corrente deslizante",
    "Petite GG mini bag": "monograma GG pequeno (Petite GG), formato mini; sem fecho de cabeça de tigre",
    "Aphrodite shoulder bag": "formato meia-lua macio com ferragem Double G e alça de ombro",
    "Horsebit Chain shoulder bag": "ferragem Horsebit (freio) na frente e alça de corrente",
    "Neverfull tote bag": "tote aberta com cordões laterais (cinch), duas alças finas de ombro e pochete removível",
    "Diane bag": "formato baguete com aba e fecho LV Initiales; alça curta e alça transversal",
    "NéoNoé bucket bag": "formato saco (bucket) com cordão de fechamento",
    "Keepall Bandoulière travel bag": "bolsa de viagem grande com duas alças de mão e alça transversal",
    "Graceful bag": "hobo macio com alças de ombro e fecho de gancho",
}
TYPE_PT = {"alta": "Bolsa", "media": "Bolsa", "baixa": "Mochila"}
COLOUR_SHOWN = lambda c: c[0][0] if c else ""


def field(value, status, source="", reliability="", unit="", note=""):
    return {"value": value, "unit": unit, "status": status, "source": source, "reliability": reliability, "note": note}


products = []
dup_rows, missing_rows = [], []
for p in pilot:
    I = ident[p["id"]]; old = OLD[p["id"]]
    brand = p["brand"]; brand_read = old["brand_evidence"].startswith("✓")
    tvotes = {}
    for ph in I["photos"]: tvotes[ph["type"]] = tvotes.get(ph["type"], 0) + 1
    tclass = max(tvotes, key=tvotes.get)
    cand = I["model_candidates"]; top = cand[0]
    is_backpack = tclass == "baixa" and "backpack" in top["model"].lower()
    category = "Mochilas" if is_backpack else "Bolsas"
    priority = "baixa" if is_backpack else ("alta" if tclass == "alta" else "media")
    fam_key = f"{brand}|{FAMILY_OF.get(top['model'], '')}"; fam = SPECS["families"].get(fam_key)
    agree = top["photo_votes"] / len(p["files"])
    model_conf = "média" if (top["p"] >= 0.3 and agree >= 0.6) else "baixa"
    # photos (copied; originals untouched)
    pdir = os.path.join(OUT, BRAND_DIR[brand], p["id"]); sdir = os.path.join(pdir, "supplier")
    for d in ("supplier", "authorized-images", "reference-only"): os.makedirs(os.path.join(pdir, d), exist_ok=True)
    cl_inner = next((c["inner"] for post in audit["posts"].values() for c in post["clusters"] if p["files"][0] in c["files"]), None)
    photos = []
    for k, ph in enumerate(sorted(I["photos"], key=lambda x: x["file"])):
        f = ph["file"]; dst = os.path.join(sdir, f)
        if not os.path.exists(dst): shutil.copy2(os.path.join(IMAGES, f), dst)
        w, h = map(int, ph["res"].split("x")); q = min(1.0, (min(w, h) / 1080) * 0.5 + min(ph["sharp"], 800) / 800 * 0.5)
        post = f.split("_")[0]
        photos.append({"photo_id": f"{p['id']}-F{k + 1:02d}", "file": f, "origin": "fornecedor",
                       "origin_label": "Foto original do fornecedor", "source_url": "https://whatsapp.com/channel/0029VaezRTXDDmFaE456uB39",
                       "source_site": f"Canal WhatsApp do fornecedor - publicação {post}", "original_filename": f, "resolution": ph["res"],
                       "sha256": manifest.get(f, {}).get("sha256", ""), "angle": ph["angle"], "angle_conf": ph["angle_p"], "angle_status": "sugerido_ia",
                       "sharpness": ph["sharp"], "quality": round(q, 2),
                       "model_match": f"mesmo grupo de fotos (semelhança média {cl_inner:.2f})" if cl_inner else "", "model_match_conf": round(cl_inner or 0, 2),
                       "variant_match_conf": round(cl_inner or 0, 2), "rights": "fornecedor_uso_a_confirmar",
                       "rights_label": "Foto do fornecedor - autorização de uso comercial a confirmar com o fornecedor",
                       "collected": manifest.get(f, {}).get("collected_at", "") or post, "published": manifest.get(f, {}).get("publication_datetime", ""), "publishable": False})
    order = sorted(photos, key=lambda x: (x["angle"] != "frente", -x["quality"]))
    featured = order[0]["photo_id"]
    # specifications (verified only where a source exists AND the size is confirmed -> here never yet)
    sizes = []
    if fam:
        for sz, s in fam["sizes"].items():
            sizes.append({"size": sz, "dims_cm": s["dims_cm"], "order": s["order"], "status": s["status"], "conflict": s["conflict"], "sources": s["sources"]})
    A = I["attributes"]
    specs = {
        "Marca": field(brand, "verificado" if brand_read else "a_confirmar", "OCR na própria foto do fornecedor" if brand_read else old["brand_evidence"], "foto do fornecedor" if brand_read else "IA (palpite)"),
        "Modelo": field(fam["official_name"] if fam else top["model"], "proposto", "IA local (CLIP ViT-L/14 + SigLIP) sobre todas as fotos", "palpite - conferir", note=f"{top['photo_votes']}/{len(p['files'])} fotos votam neste modelo"),
        "Tamanho": field("", "pendente", note="não é possível determinar o tamanho pela foto; escolha entre os tamanhos oficiais listados"),
        "Cor": field(COLOUR_SHOWN(A["cor"]), "proposto", "IA local", "palpite - conferir"),
        "Material": field(COLOUR_SHOWN(A["mat"]), "proposto", "IA local", "palpite - conferir"),
        "Largura": field("", "pendente", unit="cm", note="depende do tamanho"), "Altura": field("", "pendente", unit="cm", note="depende do tamanho"),
        "Profundidade": field("", "pendente", unit="cm", note="depende do tamanho"),
        "Alça": field(COLOUR_SHOWN(A["alca"]), "proposto", "IA local", "palpite - conferir"),
        "Fechamento": field(COLOUR_SHOWN(A["fecho"]), "proposto", "IA local", "palpite - conferir"),
        "Ferragem": field(COLOUR_SHOWN(A["ferragem"]), "proposto", "IA local", "palpite - conferir"),
        "Compartimentos": field("", "pendente", note="sem fonte verificada"),
    }
    tipo = TYPE_PT[tclass] if tclass in TYPE_PT else "Bolsa"
    model_name = specs["Modelo"]["value"]
    desc = {
        "title": f"{tipo} {brand}",
        "title_proposed": f"{tipo} {brand} {model_name}",
        "short": f"{tipo} {brand}" + (" - marca identificada na peça." if brand_read else " (marca a confirmar).") + " Peça sob consulta.",
        "long": (f"{tipo} {brand}" + (f", modelo proposto {model_name} (a confirmar)" if model_name else "") + ". "
                 "As fotografias são do próprio fornecedor. Tamanho e medidas serão informados após a confirmação do tamanho exato. "
                 "Disponibilidade, preço e condição da peça são confirmados individualmente pela equipe Grifes de Luxo."),
        "status": "rascunho - depende da confirmação de modelo e tamanho",
    }
    merged = p.get("merges", [])
    for m in merged:
        if m == p["id"]: continue
        mo = OLD[m]
        moved = [x["file"] for x in mo["photos"] if x["file"] in p["files"]]
        left = [x["file"] for x in mo["photos"] if x["file"] not in p["files"]]
        a = next((x for x in audit["merge"] if x["a"] == p["id"] and x["b"] == m), {})
        dup_rows.append({"product": p["id"], "duplicate": m, "decision": "fundido (reversível)", "confidence": "alta" if a.get("mean", 0) >= 0.72 else "média",
                         "evidence": f"mesmo grupo de fotos na publicação do fornecedor; semelhança média {a.get('mean')} / máx {a.get('max')}",
                         "photos_moved": len(moved), "photos_not_moved": len(left),
                         "note": ("fotos não movidas pertencem a outro grupo (outra bolsa) - " + ", ".join(left)) if left else ""})
    # uncertain suggestions: other products sharing photos of this product's cluster
    for c in [c for post in audit["posts"].values() for c in post["clusters"] if p["files"][0] in c["files"]]:
        for other in c["products"]:
            if other != p["id"] and other not in merged:
                a = next((x for x in audit["merge"] if x["a"] == p["id"] and x["b"] == other), {})
                dup_rows.append({"product": p["id"], "duplicate": other, "decision": "sugestão - revisar", "confidence": "incerta",
                                 "evidence": f"{other} usa fotos do mesmo grupo; também tem fotos de outras publicações (semelhança média {a.get('mean')})",
                                 "photos_moved": 0, "photos_not_moved": "", "note": "não fundido automaticamente: grupo misto"})
    vf = (verify or {}).get("products", {}).get(p["id"])
    rec = {
        "id": p["id"], "brand": brand, "category": category, "priority": priority, "type_votes": tvotes,
        "brand_status": "verificada" if brand_read else "a_confirmar", "brand_evidence": old["brand_evidence"],
        "model": {"proposed": model_name, "status": "proposto", "confidence": model_conf,
                  "candidates": [{**c, "traits": TRAITS.get(c["model"], "")} for c in cand],
                  "reference_url": (fam["sizes"][next(iter(fam["sizes"]))]["sources"][0]["url"] if fam else ""),
                  "reference_check": vf or "indisponível: fontes de referência bloquearam o acesso automático deste servidor"},
        "size": {"value": "", "status": "pendente", "options": sizes},
        "specs": specs, "description": desc,
        "photos": photos, "featured": featured, "photo_order": [x["photo_id"] for x in order], "reference_photos": [],
        "merged_from": [m for m in merged if m != p["id"]],
        "merged_records": [{"id": m, "brand": OLD[m]["brand"], "colour": OLD[m]["colour"], "files": [x["file"] for x in OLD[m]["photos"]]}
                           for m in merged if m != p["id"]],
        "merge_log": [{"action": "merge", "into": p["id"], "from": r["duplicate"], "date": NOW, "evidence": r["evidence"], "reversible": True}
                      for r in dup_rows if r["product"] == p["id"] and r["decision"].startswith("fundido")],
        "duplicate_risk": "baixo" if not [r for r in dup_rows if r["product"] == p["id"] and r["confidence"] == "incerta"] else "médio",
        "checklist": {k: False for k in ("marca", "modelo", "variante", "mesmas_fotos", "quatro_fotos", "medidas", "descricao", "sem_duplicata")},
        "commercial": {"disponibilidade_fornecedor": False, "autenticidade": False, "direitos_imagem": False, "preco": "", "publicacao": False},
        "research": {"duplicatas": "concluído", "marca": "verificada (OCR)" if brand_read else "a confirmar", "modelo": f"proposto ({model_conf})",
                     "fotos": f"{len(photos)} do fornecedor; ângulos sugeridos pela IA", "fotos_online": "bloqueado (fontes recusam acesso automático)",
                     "medidas": "pendente (tamanho não confirmado)", "descricao": "rascunho"},
        "review_status": "aguardando_inspecao", "supplier": "", "price": "", "stock": "", "sku": p["id"], "notes": "",
        "updated": NOW,
    }
    missing = [k for k, v in specs.items() if v["status"] in ("pendente", "a_confirmar", "proposto")]
    for k in missing: missing_rows.append({"product": p["id"], "field": k, "status": specs[k]["status"], "note": specs[k]["note"]})
    for k in ("verso", "interior", "detalhe"):
        if not any(x["angle"] == k for x in photos): missing_rows.append({"product": p["id"], "field": f"foto:{k}", "status": "a_confirmar", "note": "nenhuma foto classificada pela IA com este ângulo"})
    rec["score"] = round(30 * (top["p"] if model_conf == "média" else top["p"] * 0.5) / max(c["p"] for c in cand)
                         + 20 * min(1, len(photos) / 4) + 15 * (sum(x["quality"] for x in photos) / len(photos))
                         + 15 * (1 if brand_read else 0.3) + 10 * (0 if is_backpack else 1) + 10 * (1 if rec["duplicate_risk"] == "baixo" else 0.5), 1)
    # per-product files
    json.dump(rec, open(os.path.join(pdir, "product.json"), "w", encoding="utf-8"), ensure_ascii=False, indent=1)
    json.dump({"specs": specs, "size_options": sizes}, open(os.path.join(pdir, "specifications.json"), "w", encoding="utf-8"), ensure_ascii=False, indent=1)
    json.dump({"photos": [{k: x[k] for k in ("photo_id", "file", "origin", "source_url", "source_site", "rights", "sha256")} for x in photos],
               "specs_sources": [s for o in sizes for s in o["sources"]], "brand_evidence": old["brand_evidence"]},
              open(os.path.join(pdir, "sources.json"), "w", encoding="utf-8"), ensure_ascii=False, indent=1)
    with open(os.path.join(pdir, "description.txt"), "w", encoding="utf-8") as fh:
        fh.write(f"TÍTULO (seguro): {desc['title']}\nTÍTULO (proposto, a confirmar): {desc['title_proposed']}\n\nCURTA: {desc['short']}\n\nDETALHADA: {desc['long']}\n\nFICHA TÉCNICA\n")
        for k in ("Marca", "Modelo", "Cor", "Material", "Largura", "Altura", "Profundidade", "Alça", "Fechamento", "Compartimentos"):
            v = specs[k]; fh.write(f"{k}: {v['value'] + (' ' + v['unit'] if v['value'] and v['unit'] else '') if v['status'] == 'verificado' else ('[' + v['status'].replace('_', ' ') + (': ' + v['value'] if v['value'] else '') + ']')}\n")
    products.append(rec)

# ---------- catalogue-wide outputs ----------
cat = {"generated": NOW, "products": products, "duplicates": dup_rows, "config": {"weights": {"modelo": 30, "fotos": 20, "qualidade": 15, "marca": 15, "categoria": 10, "duplicata": 10}}}
json.dump(cat, open(os.path.join(OUT, "catalog.json"), "w", encoding="utf-8"), ensure_ascii=False, indent=1)


def wcsv(name, rows, cols):
    with open(os.path.join(OUT, name), "w", newline="", encoding="utf-8-sig") as fh:
        w = csv.DictWriter(fh, fieldnames=cols, extrasaction="ignore"); w.writeheader(); [w.writerow(r) for r in rows]


wcsv("products.csv", [{"id": p["id"], "brand": p["brand"], "brand_status": p["brand_status"], "category": p["category"], "priority": p["priority"],
                       "model_proposed": p["model"]["proposed"], "model_confidence": p["model"]["confidence"], "size": "pendente",
                       "photos_supplier": len(p["photos"]), "merged_from": ";".join(p["merged_from"]), "duplicate_risk": p["duplicate_risk"],
                       "score": p["score"], "review_status": p["review_status"]} for p in products],
     ["id", "brand", "brand_status", "category", "priority", "model_proposed", "model_confidence", "size", "photos_supplier", "merged_from", "duplicate_risk", "score", "review_status"])
wcsv("image-sources.csv", [{"product": p["id"], **x} for p in products for x in p["photos"]],
     ["product", "photo_id", "file", "origin_label", "source_url", "source_site", "original_filename", "resolution", "sha256", "angle", "angle_conf",
      "model_match_conf", "variant_match_conf", "rights", "collected", "publishable"])
wcsv("product-specifications.csv", [{"product": p["id"], "field": k, **v} for p in products for k, v in p["specs"].items()] +
     [{"product": p["id"], "field": f"tamanho {o['size']}", "value": json.dumps(o["dims_cm"], ensure_ascii=False) if o["dims_cm"] else "", "unit": "cm",
       "status": o["status"], "source": " | ".join(s["url"] for s in o["sources"]), "reliability": "/".join(sorted({s["reliability"] for s in o["sources"]})),
       "note": o["conflict"] or ""} for p in products for o in p["size"]["options"]],
     ["product", "field", "value", "unit", "status", "source", "reliability", "note"])
wcsv("duplicate-report.csv", dup_rows, ["product", "duplicate", "decision", "confidence", "evidence", "photos_moved", "photos_not_moved", "note"])
wcsv("missing-information.csv", missing_rows, ["product", "field", "status", "note"])
# WooCommerce product CSV importer format - DRAFT, consult-only, never purchasable
wcsv("woocommerce-draft.csv", [{"SKU": p["id"], "Name": p["description"]["title"], "Published": -1, "Type": "simple", "Visibility in catalog": "visible",
                                "Short description": p["description"]["short"], "Description": p["description"]["long"], "Regular price": "",
                                "Categories": "Mochilas" if p["category"] == "Mochilas" else f"Bolsas > {p['brand']}", "Brands": p["brand"],
                                "Allow customer reviews?": 0, "Meta: _grifes_sale_gate": "yes", "Meta: _grifes_sale_ok": "no",
                                "Meta: _grifes_brand_confirmed": "yes" if p["brand_status"] == "verificada" else "no", "Meta: _grifes_model": "",
                                "Images": ""} for p in products],
     ["SKU", "Name", "Published", "Type", "Visibility in catalog", "Short description", "Description", "Regular price", "Categories", "Brands",
      "Allow customer reviews?", "Meta: _grifes_sale_gate", "Meta: _grifes_sale_ok", "Meta: _grifes_brand_confirmed", "Meta: _grifes_model", "Images"])

# dashboard data (V2 view)
os.makedirs(REVIEW, exist_ok=True)
with open(os.path.join(REVIEW, "pro-data.js"), "w", encoding="utf-8") as fh:
    fh.write("window.PRO = " + json.dumps({"generated": NOW, "products": products, "duplicates": dup_rows, "config": cat["config"],
                                           "known_ids": sorted(OLD),  # SKUs already used in the store / priority-40 (never reused)
                                           "targets": {"Gucci": 10, "Louis Vuitton": 10, "Prada": 10, "Hermès": 10},
                                           "imgBase": "../../raw/images/"}, ensure_ascii=False) + ";\n")
shutil.copyfile(os.path.join(HERE, "..", "dashboard", "professional.html"), os.path.join(REVIEW, "professional.html"))
tm = json.load(open(os.path.join(WORK, "timings.json"), encoding="utf-8")) if os.path.exists(os.path.join(WORK, "timings.json")) else {}
L = [f"# Catálogo profissional V2 - relatório de extração (piloto)", "", f"Gerado: {NOW}. Tudo local; nenhuma foto do fornecedor foi enviada para serviços externos.", "",
     "## Produtos do piloto", "", "| Produto | Categoria | Marca | Modelo proposto | Confiança | Fotos do fornecedor | Fundido de | Tamanho | Medidas |", "|---|---|---|---|---|---|---|---|---|"]
for p in products:
    L.append(f"| {p['id']} | {p['category']} ({p['priority']}) | {p['brand']} ({p['brand_status']}) | {p['model']['proposed']} | {p['model']['confidence']} "
             f"({p['model']['candidates'][0]['photo_votes']}/{len(p['photos'])} fotos) | {len(p['photos'])} | {', '.join(p['merged_from']) or '-'} | pendente | pendente |")
L += ["", "## Candidatos de modelo (IA local, não confirmados)", ""]
for p in products:
    L.append(f"- **{p['id']}**: " + "; ".join(f"{c['model']} {c['p']:.0%} ({c['photo_votes']} fotos)" for c in p["model"]["candidates"][:3]))
L += ["", "## Duplicatas", "", "| Produto | Duplicata | Decisão | Confiança | Evidência |", "|---|---|---|---|---|"]
L += [f"| {d['product']} | {d['duplicate']} | {d['decision']} | {d['confidence']} | {d['evidence']} {d['note']} |" for d in dup_rows]
L += ["", "## Contagens", "",
      f"- Fotos originais do fornecedor: {sum(len(p['photos']) for p in products)}",
      "- Fotos adicionais autorizadas: 0 (nenhuma fonte com autorização de uso)",
      "- Fotos de referência (só pesquisa): 0 (fontes de referência recusaram acesso automático)",
      f"- Perspectivas faltando (verso/interior/detalhe, segundo a IA): {sum(1 for r in missing_rows if r['field'].startswith('foto:'))}",
      f"- Modelos não confirmados: {len(products)}", f"- Produtos sem medidas verificadas: {len(products)}",
      f"- Duplicatas detectadas: {len([d for d in dup_rows if d['decision'].startswith('fundido')])} fundidas, {len([d for d in dup_rows if d['confidence'] == 'incerta'])} sugestões incertas",
      f"- Mochilas na categoria secundária: {sum(1 for p in products if p['category'] == 'Mochilas')}", "",
      "## Tempo de processamento", ""] + [f"- {k}: {v}" for k, v in tm.items()] + ["", "## Limitações", "",
      "- gucci.com, louisvuitton.com e hermes.com respondem 'Access denied' a este servidor; Mytheresa/Farfetch/Saks/Vestiaire também bloqueiam. Medidas vêm do índice de busca (status 'fonte_indexada') e precisam ser conferidas no link.",
      "- Rebag (revendedor que permite rastreamento) limitou a taxa de acesso (HTTP 429): a verificação por fotos de referência não foi concluída.",
      "- O tamanho (PM/MM/GM, mini/small/medium) não pode ser determinado pela foto: as medidas ficam pendentes até o tamanho ser confirmado.",
      "- Ângulos das fotos (frente/verso/interior/detalhe) são sugestões da IA com baixa confiabilidade para mochilas e fotos de detalhe.",
      "- Florence-2 (legendas/OCR) é incompatível com a versão instalada do transformers: atributos vêm de classificação zero-shot.",
      "- Nenhuma foto online foi coletada para publicação: não há fonte com autorização de uso comercial."]
open(os.path.join(OUT, "extraction-report.md"), "w", encoding="utf-8").write("\n".join(L) + "\n")
print(f"{len(products)} products -> {OUT}")
for p in products:
    print(f"  {p['id']}: {p['category']}/{p['priority']} | model {p['model']['proposed']} ({p['model']['confidence']}) | {len(p['photos'])} photos | "
          f"merged {p['merged_from']} | score {p['score']}")
print(f"duplicates: {len(dup_rows)} rows; missing: {len(missing_rows)} rows")
