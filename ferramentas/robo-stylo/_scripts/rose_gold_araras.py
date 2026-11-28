# -*- coding: utf-8 -*-
"""Põe a variação Rose Gold em todas as fichas de arara de parede (APC, APC80, APM...).
Copia preço, custo, peso e medidas da variação Preto. Pula a ficha que já tem Rose Gold.
Roda uma vez só (trava _rose-gold-araras-feito.txt). Sem --aplicar só mostra o que faria.
Backup: ficha.md.bak-<data> na mesma pasta."""
import json, re, sys, shutil, unicodedata
from datetime import datetime
from pathlib import Path

RAIZ = Path(sys.argv[1]) if len(sys.argv) > 1 and not sys.argv[1].startswith("--") else Path(r"C:\projetos\robo-stylo\produtos")
APLICAR = "--aplicar" in sys.argv
TRAVA = RAIZ.parent / "_rose-gold-araras-feito.txt"
CARIMBO = datetime.now().strftime("%Y%m%d-%H%M")
log = []


def say(t):
    print(t)
    log.append(t)


def sem_acento(t):
    return "".join(c for c in unicodedata.normalize("NFD", str(t or "")) if unicodedata.category(c) != "Mn").lower()


def pastas():
    for lugar in (RAIZ, RAIZ / "feitos"):
        if lugar.is_dir():
            for p in sorted(lugar.iterdir()):
                if p.is_dir() and not p.name.startswith("_") and p.name.lower() != "feitos" and (p / "ficha.md").exists():
                    yield p


def main():
    if TRAVA.exists() and APLICAR:
        print(f"Já rodou antes ({TRAVA}). Nada feito.")
        return
    n = 0
    for pasta in pastas():
        txt = (pasta / "ficha.md").read_text(encoding="utf-8")
        blocos = list(re.finditer(r"```json\s*(.*?)```", txt, re.S))
        if not blocos:
            continue
        b = blocos[-1]
        try:
            d = json.loads(b.group(1))
        except Exception as e:
            say(f"[pulei] {pasta.name}: json com erro ({e})")
            continue
        nome = sem_acento(d.get("nome") or pasta.name)
        if not ("arara" in nome and "parede" in nome):
            continue
        vs = [v for v in (d.get("variacoes") or []) if isinstance(v, dict)]
        if any("rose" in sem_acento(v.get("valor")) for v in vs):
            say(f"[já tem] {pasta.name}")
            continue
        preto = next((v for v in vs if sem_acento(v.get("valor")).startswith("pret")), None) or (vs[0] if vs else None)
        if not preto:
            say(f"[pulei] {pasta.name}: ficha sem variações")
            continue
        nova = json.loads(json.dumps(preto, ensure_ascii=False))
        nova["valor"] = "Rose Gold"
        cod = str(preto.get("codigo") or "")
        base = re.sub(r"-(PT|PRETO|P)$", "", cod, flags=re.I) if "-" in cod else (cod or str(d.get("codigo") or pasta.name.split()[0]))
        usados = {str(v.get("codigo") or "").lower() for v in vs}
        novo_cod, k = f"{base}-RG", 2
        while novo_cod.lower() in usados:
            novo_cod, k = f"{base}-RG{k}", k + 1
        nova["codigo"] = novo_cod
        nova["fotos"] = []          # sem foto rose gold ainda: o robô usa as do produto
        nova.pop("id_site", None)
        # entra antes do "Cor à escolha"
        pos = next((i for i, v in enumerate(d["variacoes"]) if isinstance(v, dict) and "escolha" in sem_acento(v.get("valor"))), len(d["variacoes"]))
        d["variacoes"].insert(pos, nova)
        novo_txt = txt[:b.start()] + "```json\n" + json.dumps(d, ensure_ascii=False, indent=2) + "\n```" + txt[b.end():]
        if APLICAR:
            shutil.copy2(pasta / "ficha.md", pasta / f"ficha.md.bak-{CARIMBO}")
            (pasta / "ficha.md").write_text(novo_txt, encoding="utf-8")
        n += 1
        say(f"[rose gold] {pasta.name}: {novo_cod} · venda {nova.get('venda')} · estoque {nova.get('estoque')}")
    say(f"\n{n} ficha(s) com Rose Gold nova.")
    if APLICAR:
        TRAVA.write_text("\n".join(log), encoding="utf-8")
    print("\nAPLICADO" if APLICAR else "\nSÓ TESTE (use --aplicar)")


main()
