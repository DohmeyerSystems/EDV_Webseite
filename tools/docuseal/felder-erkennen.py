"""Felder des Wartungsvertrags für DocuSeal aus dem PDF ableiten.

Findet die Leerstellen (Tabellenzellen, Unterstrich-Linien, Kästchen) mit pdfplumber und schreibt sie als
Felder mit Name, Typ, Rolle, Pflicht und Position (relativ zur Seite, 0..1) in eine JSON-Datei, die
tools/docuseal/vorlage-einrichten.php an die DocuSeal-API schickt. Gleichnamige Felder (Unterschrift im
Vertrag und in der AVV) werden ein Feld mit zwei Stellen, damit man nur einmal unterschreibt.
Nach jeder Änderung am Vertrag neu laufen lassen: python3 -I tools/docuseal/felder-erkennen.py tools/docuseal/wartungsvertrag.pdf tools/docuseal/felder.json
"""
import json
import re
import sys

import pdfplumber

SRC, OUT_JSON = sys.argv[1:3]
ANBIETER = 'Dohmeyer Systems'
KUNDE = 'Kunde'

# name -> {type, role, required, areas: [(page, x0, top, x1, bottom)], options?}
fields = {}


def add(name, ftype, role, required, page, box, option=None):
    f = fields.setdefault(name, {'type': ftype, 'role': role, 'required': required, 'areas': []})
    assert f['type'] == ftype and f['role'] == role, name
    f['areas'].append({'page': page, 'box': [round(v, 2) for v in box], 'option': option})


def norm(s):
    return re.sub(r'\s+', ' ', (s or '')).strip()


pdf = pdfplumber.open(SRC)
pages = pdf.pages


def tables_with_rows(page):
    for t in page.find_tables():
        texts = t.extract()
        for row, txt in zip(t.rows, texts):
            yield row, [norm(c) for c in txt]


def cell_box(cell, pad=2.5):
    x0, top, x1, bottom = cell
    return (x0 + pad, top + pad, x1 - pad, bottom - pad)


def boxes_in(page, cell):
    """Kästchen (☐) in einer Zelle, von oben nach unten, links nach rechts"""
    x0, top, x1, bottom = cell
    bs = [c for c in page.chars if c['text'] == '☐' and x0 <= c['x0'] <= x1 and top <= c['top'] <= bottom]
    return sorted(bs, key=lambda c: (round(c['top']), c['x0']))


def lines_in(page, cell):
    x0, top, x1, bottom = cell
    ws = [w for w in page.extract_words() if re.fullmatch(r'_{4,}', w['text'])
          and x0 <= w['x0'] <= x1 and top <= w['top'] <= bottom]
    return sorted(ws, key=lambda w: (round(w['top']), w['x0']))


def chk(c):
    return (c['x0'], c['top'], c['x1'], c['top'] + (c['x1'] - c['x0']))


def line_box(w, up=4.0):
    return (w['x0'], w['top'] - up, w['x1'], w['bottom'] + 1)


# ── Zuordnung der Tabellenzeilen: erste Spalte → Felder ────────────────────────
TEXT_ROWS = {  # Bezeichnung → (Feldname, Rolle, Pflicht, Typ)
    'Firma': ('Firma', KUNDE, True, 'text'),
    'Anschrift': ('Anschrift', KUNDE, True, 'text'),
    'Vertreten durch': ('Vertreten durch', KUNDE, True, 'text'),
    'USt-IdNr.': ('USt-IdNr.', KUNDE, False, 'text'),
    'Vertragsbeginn': ('Vertragsbeginn', ANBIETER, True, 'date'),
    'Servicezeiten': ('Abweichung Servicezeiten', ANBIETER, False, 'text'),
    'Reaktionszeiten': ('Abweichung Reaktionszeiten', ANBIETER, False, 'text'),
    'Datensicherung (wer, wie oft, Aufbewahrung)': ('Abweichung Datensicherung', ANBIETER, False, 'text'),
    'Update-Rhythmus': ('Abweichung Update-Rhythmus', ANBIETER, False, 'text'),
    'Weitere Vereinbarungen': ('Weitere Vereinbarungen', ANBIETER, False, 'text'),
}
LINE_ROWS = {  # Zeile mit „______ €“ o. Ä.
    'Monatspauschale (netto)': ('Monatspauschale netto in Euro', ANBIETER, True),
    'Stundenkontingent je Monat': ('Stundenkontingent je Monat', ANBIETER, False),
    'Stundensatz Zusatzaufwand (netto)': ('Stundensatz netto in Euro', ANBIETER, True),
}
AVV_BOXES = {
    'Art und Zweck': ['Zweck Wartung und Fehlerbehebung', 'Zweck Datensicherung', 'Zweck Sonstiges'],
    'Art der Daten': ['Daten Kontaktdaten', 'Daten Kunden- und Vertragsdaten', 'Daten Rechnungs- und Zahlungsdaten',
                      'Daten Zugangsdaten', 'Daten Nutzungs- und Protokolldaten', 'Daten Anfragen und Tickets', 'Daten Sonstige'],
    'Betroffene Personen': ['Betroffene Kunden und Interessenten', 'Betroffene Websitebesucher', 'Betroffene Beschäftigte',
                            'Betroffene Sonstige'],
}
CONTACTS = {'Anbieter': ('Anbieter', ANBIETER), 'Kunde': ('Ansprechpartner', KUNDE), 'Kunde, Vertretung': ('Vertretung', KUNDE)}

systems_row = 0
for pi, page in enumerate(pages):
    for row, txt in tables_with_rows(page):
        label, cells = txt[0], row.cells
        if label in TEXT_ROWS and len(cells) > 1 and cells[1]:
            name, role, req, ftype = TEXT_ROWS[label]
            add(name, ftype, role, req, pi, cell_box(cells[1]))
        elif label in LINE_ROWS:
            name, role, req = LINE_ROWS[label]
            add(name, 'text', role, req, pi, line_box(lines_in(page, cells[1])[0]))
        elif label == 'Website-Wartung':
            b = boxes_in(page, cells[1])
            add('Website-Wartung', 'radio', ANBIETER, False, pi, chk(b[0]), 'Basis')
            add('Website-Wartung', 'radio', ANBIETER, False, pi, chk(b[1]), 'Plus')
        elif label == 'Individualsoftware':
            add('Softwarepflege', 'checkbox', ANBIETER, False, pi, chk(boxes_in(page, cells[1])[0]))
        elif label == 'Weitere Wartung':
            add('Weitere Wartung', 'checkbox', ANBIETER, False, pi, chk(boxes_in(page, cells[1])[0]))
            add('Weitere Wartung Beschreibung', 'text', ANBIETER, False, pi, line_box(lines_in(page, cells[1])[0]))
        elif label == 'Zahlungsweise':
            for b, opt in zip(boxes_in(page, cells[1]), ['Rechnung', 'SEPA-Lastschrift', 'Stripe']):
                add('Zahlungsweise', 'radio', ANBIETER, True, pi, chk(b), opt)
        elif label in AVV_BOXES:
            bs, ls = boxes_in(page, cells[1]), lines_in(page, cells[1])
            names = AVV_BOXES[label]
            assert len(bs) == len(names), (label, len(bs))
            for b, n in zip(bs, names):
                add(n, 'checkbox', KUNDE, False, pi, chk(b))
            add(names[-1] + ' Beschreibung', 'text', KUNDE, False, pi, line_box(ls[-1]))
        elif label == '' and len(cells) == 4 and all(c for c in cells) and not any(txt):
            # leere Zeile der Tabelle „Betreute Systeme“
            systems_row += 1
            for c, col in zip(cells, ['Name', 'Adresse', 'Software', 'Hoster']):
                add(f'System {systems_row} {col}', 'text', ANBIETER, systems_row == 1 and col in ('Name', 'Adresse'), pi, cell_box(c))
        elif label in CONTACTS and len(cells) == 4:
            prefix, role = CONTACTS[label]
            for c, col, filled in zip(cells[1:], ['Name', 'E-Mail', 'Telefon'], txt[1:]):
                if not filled:
                    add(f'{prefix} {col}', 'text', role, label == 'Kunde' and col != 'Telefon', pi, cell_box(c))

    # Unterschriftenblöcke und freie Linien außerhalb von Tabellen
    words = page.extract_words()
    for w in words:
        if not re.fullmatch(r'_{4,}', w['text']):
            continue
        same_line = norm(' '.join(x['text'] for x in words if abs(x['top'] - w['top']) < 3 and x['x1'] <= w['x0'] + 1
                                  and x['x0'] > w['x0'] - 260))
        below = norm(' '.join(x['text'] for x in words if 0 < x['top'] - w['top'] < 18 and abs(x['x0'] - w['x0']) < 40))
        above = norm(' '.join(x['text'] for x in words if 0 < w['top'] - x['top'] < 16 and abs(x['x0'] - w['x0']) < 120))
        left = w['x0'] < page.width / 2
        if same_line.endswith('Ort, Datum:'):
            add('Ort und Datum ' + ('Anbieter' if left else 'Kunde'), 'text', ANBIETER if left else KUNDE, True, pi, line_box(w))
        elif same_line.endswith('Druckbuchstaben:') or (not same_line and above.endswith('Druckbuchstaben:')):
            add('Name und Funktion Kunde', 'text', KUNDE, True, pi, (w['x0'], w['top'] - 4, max(w['x1'], page.width - 72), w['bottom'] + 1))
        elif same_line.endswith('ausdrücklich vermerkt ist:'):
            add('Besondere Kategorien nach Art. 9 DSGVO', 'text', KUNDE, False, pi, line_box(w))
        elif below.startswith('Für den'):
            add('Unterschrift ' + ('Anbieter' if left else 'Kunde'), 'signature', ANBIETER if left else KUNDE, True, pi,
                (w['x0'], w['top'] - 34, w['x1'], w['bottom'] + 1))

# Plausibilität: alle Leerstellen gefunden, Unterschriften je zweimal (Vertrag und AVV)
EXPECTED_FIELDS = 60
assert len(fields) == EXPECTED_FIELDS, f'{len(fields)} Felder statt {EXPECTED_FIELDS} gefunden: Hat sich das PDF geändert?'
expect_twice = ['Ort und Datum Anbieter', 'Ort und Datum Kunde', 'Name und Funktion Kunde', 'Unterschrift Anbieter', 'Unterschrift Kunde']
for n in expect_twice:
    assert len(fields.get(n, {}).get('areas', [])) == 2, (n, fields.get(n))
assert systems_row == 3, systems_row
assert len(fields['Zahlungsweise']['areas']) == 3

# ── JSON für DocuSeal ──────────────────────────────────────────────────────────
sizes = [(p.width, p.height) for p in pages]
TITLES = {  # was der Unterzeichnende als Schritt sieht, wo der Feldname nur der Eindeutigkeit dient
    'Ort und Datum Kunde': 'Ort, Datum', 'Ort und Datum Anbieter': 'Ort, Datum',
    'Unterschrift Kunde': 'Unterschrift', 'Unterschrift Anbieter': 'Unterschrift',
    'Name und Funktion Kunde': 'Name und Funktion (in Druckbuchstaben)',
    'Zweck Sonstiges Beschreibung': 'Weiterer Zweck', 'Daten Sonstige Beschreibung': 'Weitere Datenarten',
    'Betroffene Sonstige Beschreibung': 'Weitere betroffene Personen',
}
FONT_SIZE = 9  # einheitlich, sonst passt DocuSeal die Größe jedem Feld einzeln an
out = []
for name, f in fields.items():
    item = {'name': name, 'type': f['type'], 'role': f['role'], 'required': f['required'], 'areas': []}
    if name in TITLES:
        item['title'] = TITLES[name]
    if f['type'] in ('text', 'date'):
        item['preferences'] = {'font_size': FONT_SIZE, 'align': 'left', 'valign': 'bottom' if f['areas'][0]['box'][3] - f['areas'][0]['box'][1] < 16 else 'center'}
    if f['type'] == 'date':
        item['preferences']['format'] = 'DD.MM.YYYY'
    if f['type'] == 'radio':
        item['options'] = []
        for a in f['areas']:
            if a['option'] not in item['options']:
                item['options'].append(a['option'])
    for a in f['areas']:
        w, h = sizes[a['page']]
        x0, top, x1, bottom = a['box']
        area = {'page': a['page'], 'x': round(x0 / w, 5), 'y': round(top / h, 5), 'w': round((x1 - x0) / w, 5), 'h': round((bottom - top) / h, 5)}
        if a['option']:
            area['option'] = a['option']
        item['areas'].append(area)
    out.append(item)

json.dump({'quelle': SRC.rsplit('/', 1)[-1], 'seiten': len(pages), 'felder': out}, open(OUT_JSON, 'w'), ensure_ascii=False, indent=1)
print(f'{len(out)} Felder, davon {sum(f["role"] == ANBIETER for f in out)} für {ANBIETER}')
