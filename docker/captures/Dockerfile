# Outil de dev : captures d'écran (Playwright Python + Chromium).
# L'image officielle embarque les navigateurs mais pas le paquet Python
# `playwright` : il est installé ici, à la construction (version alignée sur
# celle des navigateurs). Rien n'est installé à l'exécution.
FROM mcr.microsoft.com/playwright/python:v1.58.0-noble

RUN pip install --no-cache-dir --break-system-packages playwright==1.58.0
