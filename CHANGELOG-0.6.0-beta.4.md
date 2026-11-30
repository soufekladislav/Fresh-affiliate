# 0.6.0-beta.4 – kredity na klasické pokladně

- Odstraněna nepovinná závislost wc-blocks-checkout při klasickém WooCommerce checkoutu; tlačítka Použít/Odebrat načítají AJAX.
- Zpětná vazba při úspěšném i chybném uplatnění, aktualizace WooCommerce rekapitulace.
- Virtuální kupón už není jednorázový; limituje jej dostupný skutečný zůstatek.
- Rezervace pouze ve výši skutečně odečteného kuponu z objednávky, včetně odpovídající daně.
- Výpočet procentní provize je omezen čistou zaplacenou částkou dle nastavení daní/dopravy; slevy se neodečítají podruhé.
- Fresh Community a platební brány beze změny.
