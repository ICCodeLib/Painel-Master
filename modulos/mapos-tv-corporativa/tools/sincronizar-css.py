"""Fonte unica do CSS da TV: files/assets/css/pm_tv_corporativa.css.
Sincroniza o <style nonce> embutido das 4 views (preserva o ?v= atual dos assets; nunca rebaixa).
Uso: python3 tools/sincronizar-css.py (na raiz do modulo)"""
import pathlib, re, sys
raiz = pathlib.Path(__file__).resolve().parent.parent
css = (raiz/"files/assets/css/pm_tv_corporativa.css").read_text().strip()
views = sorted((raiz/"files/application/views/tv_corporativa").glob("*.php"))
for v in views:
    s = v.read_text()
    novo, n = re.subn(r'(<style nonce="<\?= function_exists\(\'segurancaNonceAtual\'\) \? e\(segurancaNonceAtual\(\)\) : \'\' \?>">\n).*?(\n</style>)',
                      lambda m: m.group(1)+css+m.group(2), s, count=1, flags=re.S)
    assert n==1, v
    v.write_text(novo)
    print("sincronizado", v.name)
