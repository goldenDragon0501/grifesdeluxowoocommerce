"""Build a local review page (review.html) for an import plan, so a person can check every product before upload.

  C:/devstack/ai/python/python.exe -I devtools/catalog/plan-review.py <plan-dir>

Shows exactly what import-plan.py would send: title, SKU, status, category, prices, stock, weight, box size,
description and every photo (in upload order, with its alt text). Each product can be marked OK or Exclude;
choices are kept in the browser (localStorage), and a button copies the excluded SKUs so the plan can be trimmed.
The page is a local file next to plan.json (photos linked relatively); it is not published anywhere.
"""
import html
import json
import os
import sys


def main():
    plan_dir = sys.argv[1]
    plan = json.load(open(os.path.join(plan_dir, "plan.json"), encoding="utf-8"))
    e = html.escape
    cards = []
    for p in plan["products"]:
        d = p["dimensions"]
        box = " × ".join(v for v in (d["length"], d["height"], d["width"]) if v) or "—"
        photos = "".join(
            f'<figure><a href="{e(ph["file"])}" target="_blank"><img loading="lazy" src="{e(ph["file"])}" alt="{e(ph["alt"])}"></a>'
            f'<figcaption>{i}{" · capa" if i == 1 else ""}</figcaption></figure>'
            for i, ph in enumerate(p["photos"], 1))
        warn = '<span class="warn">menos de 6 fotos</span>' if len(p["photos"]) < 6 else ""
        cards.append(f"""
<section class="card" data-sku="{e(p['sku'])}">
  <header>
    <div><span class="sku">{e(p['sku'])}</span> <span class="status">{e(p['status'])}</span> {warn}</div>
    <div class="actions"><button class="ok">OK</button><button class="ex">Excluir</button></div>
  </header>
  <h2>{e(p['name'])}</h2>
  <dl>
    <dt>Categoria</dt><dd>{e(p['category_slug'])} › {e(p['subcategory_name'])}</dd>
    <dt>Preço</dt><dd>{e(p['regular_price'] or '— (cliente preenche)')}{(' / ' + e(p['sale_price'])) if p['sale_price'] else ''}</dd>
    <dt>Estoque</dt><dd>{e(str(p['stock_quantity'])) if p['stock_quantity'] is not None else '— (cliente preenche)'}</dd>
    <dt>Peso</dt><dd>{e(p['weight'])} kg</dd>
    <dt>Embalagem</dt><dd>{e(box)}</dd>
    <dt>Fotos</dt><dd>{len(p['photos'])}</dd>
  </dl>
  <div class="desc">{p['description']}</div>
  <div class="photos">{photos}</div>
</section>""")

    page = f"""<!DOCTYPE html>
<html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Revisão — {e(plan['brand'])} ({plan['count']} rascunhos)</title>
<style>
:root{{--g:#1F3D2B;--gold:#C8A96A;--bg:#f6f4ef}}
*{{box-sizing:border-box}} body{{margin:0;font:15px/1.5 system-ui,Segoe UI,Arial;background:var(--bg);color:#1a1a1a}}
.top{{position:sticky;top:0;z-index:2;background:var(--g);color:#fff;padding:12px 20px;display:flex;flex-wrap:wrap;gap:12px;align-items:center;justify-content:space-between}}
.top b{{color:var(--gold)}} .top button{{background:var(--gold);border:0;padding:8px 14px;border-radius:4px;font-weight:600;cursor:pointer}}
main{{max-width:1200px;margin:0 auto;padding:20px}}
.note{{background:#fff;border-left:4px solid var(--gold);padding:10px 14px;margin-bottom:20px}}
.card{{background:#fff;border:2px solid #e3dfd5;border-radius:8px;padding:16px 18px;margin-bottom:22px}}
.card.is-ok{{border-color:#3c8c5a}} .card.is-ex{{border-color:#b33;opacity:.55}}
.card header{{display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap}}
.sku{{font-weight:700;letter-spacing:.04em}} .status{{background:#eee;padding:2px 8px;border-radius:10px;font-size:12px}}
.warn{{background:#fde7c7;color:#8a4b00;padding:2px 8px;border-radius:10px;font-size:12px}}
.actions button{{border:1px solid #ccc;background:#fff;padding:6px 14px;border-radius:4px;cursor:pointer;font-weight:600}}
.is-ok .ok{{background:#3c8c5a;color:#fff;border-color:#3c8c5a}} .is-ex .ex{{background:#b33;color:#fff;border-color:#b33}}
h2{{margin:8px 0 6px;font-size:19px;color:var(--g)}}
dl{{display:grid;grid-template-columns:max-content 1fr;gap:2px 14px;margin:0 0 8px;font-size:14px}} dt{{color:#666}} dd{{margin:0}}
.desc{{background:#faf9f6;padding:8px 12px;border-radius:4px;font-size:14px}} .desc ul{{margin:4px 0;padding-left:18px}}
.photos{{display:grid;grid-template-columns:repeat(auto-fill,minmax(150px,1fr));gap:10px;margin-top:12px}}
figure{{margin:0}} img{{width:100%;aspect-ratio:1;object-fit:cover;border-radius:4px;background:#eee;display:block}}
figcaption{{font-size:12px;color:#666;text-align:center}}
@media (max-width:600px){{main{{padding:10px}} .photos{{grid-template-columns:repeat(3,1fr);gap:6px}}}}
</style></head><body>
<div class="top"><div><b>{e(plan['brand'])}</b> · {plan['count']} rascunhos · <span id="sum"></span></div>
<div><button id="copy">Copiar SKUs excluídos</button> <button id="reset">Limpar marcações</button></div></div>
<main>
<p class="note">Isto é exatamente o que será enviado ao site, como <b>rascunho</b> (invisível na loja). Preço, estoque e
medidas da embalagem ficam vazios para a cliente completar no wp-admin. Clique numa foto para ampliar.
Marque <b>OK</b> ou <b>Excluir</b> em cada produto; as marcações ficam salvas neste navegador.</p>
{''.join(cards)}
</main>
<script>
const K='review:{e(os.path.basename(os.path.abspath(plan_dir)))}:'+{json.dumps(plan['count'])};
const st=JSON.parse(localStorage.getItem(K)||'{{}}');
function paint(){{let ok=0,ex=0;document.querySelectorAll('.card').forEach(c=>{{const v=st[c.dataset.sku];
c.classList.toggle('is-ok',v==='ok');c.classList.toggle('is-ex',v==='ex');if(v==='ok')ok++;if(v==='ex')ex++;}});
document.getElementById('sum').textContent=ok+' OK · '+ex+' excluídos · '+({plan['count']}-ok-ex)+' a revisar';
localStorage.setItem(K,JSON.stringify(st));}}
document.querySelectorAll('.card').forEach(c=>{{c.querySelector('.ok').onclick=()=>{{st[c.dataset.sku]=st[c.dataset.sku]==='ok'?'':'ok';paint();}};
c.querySelector('.ex').onclick=()=>{{st[c.dataset.sku]=st[c.dataset.sku]==='ex'?'':'ex';paint();}};}});
document.getElementById('copy').onclick=()=>{{const l=Object.keys(st).filter(k=>st[k]==='ex').sort().join(', ')||'(nenhum)';
navigator.clipboard.writeText(l).then(()=>alert('Copiado: '+l),()=>prompt('Copie:',l));}};
document.getElementById('reset').onclick=()=>{{if(confirm('Limpar todas as marcações?')){{for(const k in st)delete st[k];paint();}}}};
paint();
</script></body></html>"""
    out = os.path.join(plan_dir, "review.html")
    open(out, "w", encoding="utf-8").write(page)
    print("ok:", out, "-", plan["count"], "products,", sum(len(p["photos"]) for p in plan["products"]), "photos")


if __name__ == "__main__":
    main()
