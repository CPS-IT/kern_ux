# Suche mit Solr

KERN-Templates für [EXT:solr](https://extensions.typo3.org/extension/solr) (Apache Solr for
TYPO3), ab 13.1.7 auf TYPO3 13 und ab 14.0.4 auf TYPO3 14 – den Versionen mit dem Fix für
TYPO3-EXT-SA-2026-060. Ohne EXT:solr und ohne das Site Set ändert sich nichts.

## Einrichten

1. EXT:solr installieren:

   ```bash
   composer require apache-solr-for-typo3/solr
   ```

   EXT:solr braucht einen Solr-Server mit seinen Configsets: Solr 9 für EXT:solr 13,
   Solr 10 für EXT:solr 14. Die Docker-Images `typo3solr/ext-solr:<Version>` bringen beides
   mit, samt einem Core je Sprache (`core_de`, `core_en`, …).

2. In der Site-Konfiguration die Verbindung eintragen und das Set aktivieren:

   ```yaml
   dependencies:
     - kern-ux/kern-ux
     - kern-ux/search-solr
   solr_enabled_read: true
   solr_scheme_read: http
   solr_host_read: solr
   solr_port_read: 8983
   solr_path_read: /
   languages:
     -
       languageId: 0
       solr_core_read: core_de
       # …
   ```

   Auf TYPO3 14 lädt das Set das Set `apache-solr-for-typo3/solr` mit; auf TYPO3 13 gibt
   es das nicht, dort lädt `kern-ux/search-solr` die Grundkonfiguration von EXT:solr selbst.
   Ein zusätzlich eingebundenes statisches Template von EXT:solr schadet nicht.

3. Eine Ergebnisseite anlegen, darauf das Plugin „Search: Form, Result, Additional
   Components“ (`solr_pi_results`). Die Seite selbst mit „Nicht durchsuchen“ (`no_search`)
   aus dem Index nehmen – sonst ist sie ein Treffer für jede Suche.

4. `kernUx.site.searchUrl` auf die Ergebnisseite setzen. Das Suchfeld im Header schickt
   den Begriff als `q`; EXT:solr liest ihn, solange `plugin.tx_solr.search.ignoreGlobalQParameter`
   nicht gesetzt ist.

5. Indexieren: im Backend-Modul *Apache Solr → Index Queue* die Index-Queue initialisieren,
   dann den Scheduler-Task „Index Queue Worker“ einrichten.

## Meldungen im Index

Mit `georgringer/news` zusätzlich das Set `kern-ux/search-solr-news` aktivieren und die
Detailseite in den Site-Settings des News-Sets setzen:

```yaml
# config/sites/<site>/config.yaml
dependencies:
  - georgringer/news
  - kern-ux/kern-ux
  - kern-ux/search-solr
  - kern-ux/search-solr-news
```

```yaml
# config/sites/<site>/settings.yaml
news.pages.detail: 42
```

Das Set nutzt die News-Konfiguration von EXT:solr selbst, verlinkt aber auf
`news.pages.detail` statt auf die Konstante `plugin.tx_news.settings.detailPid`, die das
News-Set nicht mehr kennt – ohne die Änderung führte jeder News-Treffer ins Leere.
Zusätzlich indexiert es das Datum der Meldung als `created` (für „Neueste zuerst“) und
ihr Jahr für die Jahresfacette; die Kategorien kommen aus der Konfiguration von EXT:solr
und füllen die Themenfacette. Danach in der Index-Queue die Konfiguration `news`
initialisieren.

Die Listenansicht der News schließt sich selbst von der Indexierung aus, wie die
Original-Templates von news: ihre Teaser stehen als eigene Treffer im Index.

## Suchvorschläge

Ab zwei Zeichen schlägt `suggest.js` Suchbegriffe aus dem Index vor – im Suchfeld des
Headers und auf der Ergebnisseite. Das Skript folgt dem Combobox-Muster von ARIA 1.2:
Pfeiltasten wählen einen Begriff, Enter sucht danach, Escape schließt die Liste; eine
Statusmeldung sagt Screenreadern, wie viele Begriffe es gibt. Die Begriffe kommen vom
Endpunkt von EXT:solr (Seitentyp 7384) auf der Seite, an die das Formular schickt – in
EXT:solr 13 und 14 dieselbe Antwort, ohne das jQuery- bzw. autoComplete-Skript von
EXT:solr. Ohne JavaScript bleibt es ein normales Suchfeld.

Abschalten mit `kernUx.search.suggest: false` in den Site-Settings; das nimmt Skript,
Markierung und Endpunkt zugleich weg.

## Was das Set einstellt

| Einstellung | Wert | Warum |
|---|---|---|
| `config.index_enable` | `1` | EXT:solr indexiert eine Seite nur, wenn sie das erlaubt. Ohne den Schalter meldet jede Seite „indexing disabled“, nichts wird protokolliert, der Index bleibt leer. |
| `plugin.tx_solr.search.results.resultsHighlighting` | an, `<mark>` | Fundstellen im Ausschnitt hervorheben. |
| `plugin.tx_solr.search.spellchecking` | an | Rechtschreibvorschlag, angezeigt nur ohne Treffer. |
| `plugin.tx_solr.search.results.maxPaginatorLinks` | `7` | Höchstens sieben Seitenzahlen, dazwischen „…“. |
| `plugin.tx_solr.search.faceting.facets` | `type`, `category`, `year` | Typ, Thema, Jahr wie in GSB 11. Ersetzt die Standardfacette von EXT:solr. |
| `plugin.tx_solr.search.sorting.options` | `relevance`, `newest`, `oldest`, `title` | Eine Option je Reihenfolge, kein Umschalter für die Richtung. |
| `plugin.tx_solr.index.queue.pages.fields` | `category_stringM`, `year_intS` | Kategorien der Seite und ihr Erstellungsjahr, für die Facetten. |
| View-Pfade | Index 20 | Vor den Bootstrap-Templates von EXT:solr (Index 0 und 10). |

Facetten und Sortierung sind Links, wie der Filter der News-Liste: ohne JavaScript, die
gewählte Option ist markiert statt verlinkt und wird über „Aktive Filter“ über den
Treffern wieder entfernt. Eine Facette ohne Werte erscheint nicht – die Themenfacette also
erst, wenn Seiten oder Meldungen Kategorien haben. Die Beschriftungen von Facetten und
Sortierung sind kern_ux-Texte (`solr.facet.*`, `solr.sorting.*`) und lassen sich über
eine eigene Sprachdatei ändern.

Nach einer Änderung an den indexierten Feldern muss die Index-Queue neu initialisiert
werden; erst neu indexierte Seiten tragen die Felder.

Die Seitentemplates markieren den Inhalt von `<main>` mit `TYPO3SEARCH_begin`/`_end`, damit
Header, Navigation und Footer nicht in den Index geraten. Wer das Layout `Default`
überschreibt, übernimmt die Marker.

## Templates

Die Partials tragen die Namen und Sections von EXT:solr (`Search/Form` → `Form`,
`Result/Document` → `Document`, `Result/Pagination` → `Pagination`), damit auch die
Templates von EXT:solr, die das Set nicht überschreibt, sie finden.

| Datei | Inhalt |
|---|---|
| `Templates/Solr/Search/Results.html` | Formular, Zusammenfassung, Trefferliste, Paginierung |
| `Templates/Solr/Search/Form.html` | Plugin „Nur Formular“ |
| `Templates/Solr/Search/SolrNotAvailable.html` | Hinweis, wenn Solr nicht erreichbar ist (HTTP 503) |
| `Partials/Solr/Result/Summary.html` | Trefferzahl als Überschrift, Korrektur, Vorschlag, Hinweis ohne Treffer |
| `Partials/Solr/Result/Document.html` | ein Treffer: Typ, Titel, Ausschnitt |
| `Partials/Solr/Result/Pagination.html` | Paginierung (`kernt3-pagination`) |
| `Partials/Solr/Result/Facets.html` | Navigation „Suche eingrenzen“ mit allen Facetten |
| `Partials/Solr/Facets/Options.html` | eine Facette mit ihren Optionen |
| `Partials/Solr/Result/FacetsActive.html` | aktive Filter, je mit Entfernen-Link |
| `Partials/Solr/Result/Sorting.html` | Sortierung |

Der Typ eines Treffers kommt aus dem Solr-Feld `type`, also dem Tabellennamen, und wird
über `solr.type.<tabelle>` übersetzt. Für Tabellen ohne Übersetzung zeigt der Treffer
keinen Typ.
