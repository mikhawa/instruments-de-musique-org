#!/usr/bin/env python3
"""Captures d'écran du site de dev (outil de dev isolé, Playwright + Chromium).

Lecture seule : seuls la connexion et l'ajout au panier (bouton réel du
composant Live) sont soumis. Aucun paiement, aucune annulation, aucune
suppression, aucune création de commande.

Usage : python /scripts/captures.py [--pages a,b] [--largeurs 390,1280]
        [--themes light,dark] [--sortie /captures]
"""
from __future__ import annotations

import argparse
import json
import re
import sys
import time
from dataclasses import dataclass, field
from pathlib import Path
from urllib.parse import urlparse
import os

from playwright.sync_api import Page, sync_playwright

BASE = os.environ.get("CAPTURES_BASE_URL", "http://nginx").rstrip("/")
EMAIL = os.environ.get("CAPTURES_EMAIL", "client@example.test")
MOT_DE_PASSE = os.environ.get("CAPTURES_PASSWORD", "client-demo-2026")
HAUTEUR = 900

# nom du thème -> (cookie `theme` ou None, color_scheme émulé)
THEMES = {
    "light": ("light", "light"),
    "dark": ("dark", "dark"),
    "auto-light": (None, "light"),
    "auto-dark": (None, "dark"),
}

# Pages connues : nom -> connexion requise ?
PAGES = {
    "accueil": False,
    "famille": False,
    "instrument": False,
    "catalogue": False,
    "produit": False,
    "panier-vide": False,
    "panier-plein": False,
    "connexion": False,
    "inscription": False,
    "erreur-404": False,
    "erreur-403": False,
    "erreur-500": False,
    "compte": True,
    "commandes": True,
    "commande-detail": True,
    "adresses": True,
    "adresse-nouvelle": True,
    "compte-supprimer": True,
    "commande-adresses": True,
    "commande-recap": True,
}


@dataclass
class Releve:
    page: str
    largeur: int
    theme: str
    url: str = ""
    fichier: str = ""
    statut: int | None = None
    debordement: int | None = None
    h1: int | None = None
    data_theme: str | None = None
    console: list[str] = field(default_factory=list)
    echecs: list[str] = field(default_factory=list)
    externes: list[str] = field(default_factory=list)
    note: str = ""


def slug_url(url: str) -> str:
    chemin = urlparse(url).path.strip("/") or "accueil"
    return re.sub(r"[^a-z0-9]+", "-", chemin.lower()).strip("-")


def premier_lien(page: Page, motif: str) -> str | None:
    """Premier lien dont le chemin commence par `motif` (ex. /familles/)."""
    for href in page.eval_on_selector_all("a[href]", "els => els.map(e => e.getAttribute('href'))"):
        if href and href.startswith(motif) and len(href) > len(motif):
            return href.split("#")[0]
    return None


def decouvrir(navigateur) -> dict[str, str | None]:
    """Découvre les URL réelles depuis les données de démo."""
    ctx = navigateur.new_context(base_url=BASE)
    page = ctx.new_page()
    urls: dict[str, str | None] = {}
    page.goto("/", wait_until="networkidle")
    urls["famille"] = premier_lien(page, "/familles/")
    if urls["famille"]:
        page.goto(urls["famille"], wait_until="networkidle")
        urls["instrument"] = premier_lien(page, "/instruments/")
    page.goto("/produits", wait_until="networkidle")
    urls["produit"] = premier_lien(page, "/produits/")
    ctx.close()
    return urls


def ajouter_au_panier(page: Page, url_produit: str) -> bool:
    """Clique le vrai bouton d'ajout de la fiche produit (composant Live)."""
    page.goto(url_produit, wait_until="networkidle")
    bouton = page.locator(".add-to-cart button[data-live-action-param='add']")
    if bouton.count() == 0:
        return False
    bouton.first.click()
    page.wait_for_selector(".add-to-cart .flash", timeout=10000)
    page.wait_for_load_state("networkidle")
    return True


def se_connecter(page: Page) -> bool:
    page.goto("/connexion", wait_until="networkidle")
    page.fill("#username", EMAIL)
    page.fill("#password", MOT_DE_PASSE)
    with page.expect_navigation(wait_until="networkidle"):
        page.click(".auth-form button[type=submit]")
    return "/connexion" not in page.url


def main() -> int:
    p = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    p.add_argument("--pages", default="", help="noms séparés par des virgules (%s) ou chemins/URL arbitraires ; défaut : toutes" % ", ".join(PAGES))
    p.add_argument("--largeurs", default="390,768,1280")
    p.add_argument("--themes", default="light,dark,auto-light,auto-dark",
                   help="light, dark (cookie), auto-light, auto-dark (sans cookie, color_scheme émulé)")
    p.add_argument("--sortie", default="/captures")
    p.add_argument("--barre-debug", action="store_true", help="garder la barre de débogage Symfony (masquée par défaut)")
    a = p.parse_args()

    sortie = Path(a.sortie)
    sortie.mkdir(parents=True, exist_ok=True)
    for f in sortie.glob("*.png"):
        f.unlink()

    largeurs = [int(x) for x in a.largeurs.split(",") if x.strip()]
    themes = [t.strip() for t in a.themes.split(",") if t.strip()]
    for t in themes:
        if t not in THEMES:
            print(f"Thème inconnu : {t}", file=sys.stderr)
            return 2
    demandees = [x.strip() for x in a.pages.split(",") if x.strip()] or list(PAGES)
    hote_base = urlparse(BASE).netloc

    releves: list[Releve] = []
    sautees: list[str] = []
    debut = time.time()

    with sync_playwright() as pw:
        nav = pw.chromium.launch()
        urls = decouvrir(nav)

        for largeur in largeurs:
            for theme in themes:
                cookie, scheme = THEMES[theme]
                ctx = nav.new_context(
                    base_url=BASE,
                    viewport={"width": largeur, "height": HAUTEUR},
                    color_scheme=scheme,
                    reduced_motion="reduce",
                )
                if cookie:
                    ctx.add_cookies([{"name": "theme", "value": cookie, "url": BASE}])
                page = ctx.new_page()
                courant: dict[str, Releve | None] = {"r": None}

                def sur_console(m, c=courant):
                    if m.type in ("error", "warning") and c["r"] is not None:
                        c["r"].console.append(f"{m.type}: {m.text}"[:300])

                def sur_erreur_page(e, c=courant):
                    if c["r"] is not None:
                        c["r"].console.append(f"exception: {e}"[:300])

                def sur_echec(r, c=courant):
                    if c["r"] is not None:
                        c["r"].echecs.append(f"{r.method} {r.url} ({r.failure})"[:300])

                def sur_requete(r, c=courant):
                    if c["r"] is not None and urlparse(r.url).netloc != hote_base and not r.url.startswith("data:"):
                        c["r"].externes.append(r.url[:300])

                page.on("console", sur_console)
                page.on("pageerror", sur_erreur_page)
                page.on("requestfailed", sur_echec)
                page.on("request", sur_requete)

                def capturer(nom: str, url: str, prepare=None) -> None:
                    r = Releve(page=nom, largeur=largeur, theme=theme)
                    courant["r"] = r
                    try:
                        reponse = page.goto(url, wait_until="networkidle")
                        r.statut = reponse.status if reponse else None
                        if prepare:
                            prepare()
                        r.url = page.url.replace(BASE, "") or "/"
                        r.debordement = page.evaluate(
                            "() => { const d = document.documentElement.scrollWidth - window.innerWidth; return d > 0 ? document.documentElement.scrollWidth : 0 }"
                        )
                        r.h1 = page.locator("h1").count()
                        r.data_theme = page.evaluate("() => document.documentElement.getAttribute('data-theme')")
                        if not a.barre_debug:
                            page.add_style_tag(content=".sf-toolbar, [id^='sfwdt'] { display: none !important; }")
                        r.fichier = f"{nom}__{largeur}__{theme}.png"
                        page.screenshot(path=str(sortie / r.fichier), full_page=True)
                    except Exception as e:  # défaut de page : on le consigne, on continue
                        r.note = f"ERREUR : {e}"[:300]
                    courant["r"] = None
                    releves.append(r)

                def connecte() -> bool:
                    return bool(courant.get("connecte"))

                connecte_ok = False
                # Ordre : pages publiques, panier, connexion, pages privées.
                for nom in demandees:
                    if nom in PAGES and PAGES[nom]:
                        continue
                    if nom not in PAGES and nom.startswith(("/compte", "/commande")):
                        continue
                    traiter_public(nom, urls, capturer, page, sautees)

                besoin_connexion = [n for n in demandees if (PAGES.get(n) or (n not in PAGES and n.startswith(("/compte", "/commande"))))]
                if besoin_connexion:
                    if se_connecter(page):
                        for nom in besoin_connexion:
                            traiter_prive(nom, urls, capturer, page, sautees)
                    else:
                        sautees.append(f"pages connectées ({largeur}/{theme}) : connexion refusée")
                ctx.close()
        nav.close()

    ecrire_rapport(sortie, releves, sautees, time.time() - debut)
    print(f"{len([r for r in releves if r.fichier and not r.note])} captures, {len(releves)} relevés, "
          f"{time.time() - debut:.0f} s -> {sortie}/rapport.md")
    for s in sorted(set(sautees)):
        print("Sautée :", s)
    return 0


def traiter_public(nom, urls, capturer, page, sautees) -> None:
    statiques = {
        "accueil": "/", "catalogue": "/produits", "panier-vide": "/panier",
        "connexion": "/connexion", "inscription": "/inscription",
        "erreur-404": "/_error/404", "erreur-403": "/_error/403", "erreur-500": "/_error/500",
    }
    if nom in statiques:
        capturer(nom, statiques[nom])
    elif nom in ("famille", "instrument", "produit"):
        if urls.get(nom):
            capturer(nom, urls[nom])
        else:
            sautees.append(f"{nom} : aucun lien trouvé (base de démo vide ?)")
    elif nom == "panier-plein":
        if urls.get("produit") and ajouter_au_panier(page, urls["produit"]):
            capturer(nom, "/panier")
        else:
            sautees.append("panier-plein : produit ou bouton d'ajout introuvable")
    elif nom not in PAGES:
        url = nom if nom.startswith("http") else "/" + nom.lstrip("/")
        capturer(slug_url(url), url)
    else:
        sautees.append(f"{nom} : page inconnue")


def traiter_prive(nom, urls, capturer, page, sautees) -> None:
    statiques = {
        "compte": "/compte", "commandes": "/compte/commandes", "adresses": "/compte/adresses",
        "adresse-nouvelle": "/compte/adresses/nouvelle", "compte-supprimer": "/compte/supprimer",
    }
    if nom in statiques:
        capturer(nom, statiques[nom])
    elif nom == "commande-detail":
        page.goto("/compte/commandes", wait_until="networkidle")
        lien = None
        for h in page.eval_on_selector_all("a[href]", "els => els.map(e => e.getAttribute('href'))"):
            if h and re.fullmatch(r"/compte/commandes/[0-9a-f-]{36}", h):
                lien = h
                break
        if lien:
            capturer(nom, lien)
        else:
            sautees.append("commande-detail : aucune commande pour ce compte")
    elif nom in ("commande-adresses", "commande-recap"):
        # Le panier de session doit contenir un article (conservé ou non à la connexion).
        page.goto("/commande", wait_until="networkidle")
        if "/commande" not in page.url or "/compte/adresses" in page.url:
            if urls.get("produit"):
                ajouter_au_panier(page, urls["produit"])
                page.goto("/commande", wait_until="networkidle")
        if urlparse(page.url).path != "/commande":
            sautees.append(f"{nom} : /commande redirige vers {urlparse(page.url).path} (panier vide ou aucune adresse)")
            return
        if nom == "commande-adresses":
            capturer(nom, "/commande")
            return
        radio = page.locator("input[name=shipping]:checked")
        if radio.count() == 0:
            sautees.append("commande-recap : aucune adresse de livraison livrable")
            return
        # GET sans effet de bord (aperçu), aucune commande n'est créée.
        capturer(nom, "/commande/recapitulatif?shipping=" + radio.first.get_attribute("value"))
    elif nom not in PAGES:
        url = nom if nom.startswith("http") else "/" + nom.lstrip("/")
        capturer(slug_url(url), url)


def ecrire_rapport(sortie: Path, releves: list[Releve], sautees: list[str], duree: float) -> None:
    (sortie / "rapport.json").write_text(json.dumps([r.__dict__ for r in releves], ensure_ascii=False, indent=1))
    l = ["# Rapport de captures", "", f"Base : {BASE} — {len(releves)} relevés en {duree:.0f} s.", ""]
    if sautees:
        l += ["## Pages sautées", ""] + [f"- {s}" for s in sorted(set(sautees))] + [""]
    l += ["## Synthèse des défauts", ""]
    defauts = False
    for titre, test in (
        ("Débordement horizontal", lambda r: r.debordement),
        ("Statut HTTP >= 400 (attendu pour erreur-*)", lambda r: r.statut and r.statut >= 400 and not r.page.startswith("erreur-")),
        ("Erreurs console", lambda r: r.console),
        ("Requêtes en échec", lambda r: r.echecs),
        ("Ressources externes", lambda r: r.externes),
        ("h1 != 1", lambda r: r.h1 != 1 and not r.note),
        ("Erreur de l'outil", lambda r: r.note),
    ):
        touches = [r for r in releves if test(r)]
        if touches:
            defauts = True
            l.append(f"- **{titre}** : {len(touches)} relevé(s) — " + ", ".join(sorted({r.page for r in touches})))
    if not defauts:
        l.append("Aucun défaut constaté.")
    l += ["", "## Détail", "",
          "| Fichier | HTTP | URL finale | Débordement (scrollWidth) | h1 | data-theme | Console | Échecs | Externes |",
          "|---|---|---|---|---|---|---|---|---|"]
    for r in releves:
        l.append(f"| {r.fichier or r.page + ' (' + str(r.largeur) + '/' + r.theme + ')'} | {r.statut} | {r.url} | "
                 f"{r.debordement if r.debordement else 'non'} | {r.h1} | {r.data_theme} | {len(r.console)} | {len(r.echecs)} | {len(r.externes)} |"
                 + (f" {r.note}" if r.note else ""))
    detail = [r for r in releves if r.console or r.echecs or r.externes]
    if detail:
        l += ["", "## Messages (dédoublonnés)", ""]
        vus = set()
        for r in detail:
            for kind, items in (("console", r.console), ("échec", r.echecs), ("externe", r.externes)):
                for it in items:
                    cle = (r.page, kind, it)
                    if cle not in vus:
                        vus.add(cle)
                        l.append(f"- `{r.page}` {kind} : {it}")
    (sortie / "rapport.md").write_text("\n".join(l) + "\n")


if __name__ == "__main__":
    sys.exit(main())
