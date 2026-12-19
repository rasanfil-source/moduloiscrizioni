import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const model = readFileSync(new URL('../modulo-iscrizioni/includes/class-mi-modello-email.php', import.meta.url), 'utf8')
  + '\n'
  + readFileSync(new URL('../modulo-iscrizioni/includes/class-mi-email-text-renderer.php', import.meta.url), 'utf8')
  + '\n'
  + readFileSync(new URL('../modulo-iscrizioni/includes/trait-mi-email-html-composition.php', import.meta.url), 'utf8');
const shipment = readFileSync(new URL('../modulo-iscrizioni/includes/class-mi-spedizione-email.php', import.meta.url), 'utf8');
const portal = readFileSync(new URL('../modulo-iscrizioni/includes/class-mi-portal.php', import.meta.url), 'utf8')
  + '\n' + readFileSync(new URL('../modulo-iscrizioni/includes/trait-mi-portal-views.php', import.meta.url), 'utf8')
  + '\n' + readFileSync(new URL('../modulo-iscrizioni/includes/trait-mi-portal-event-actions.php', import.meta.url), 'utf8')
  + '\n' + readFileSync(new URL('../modulo-iscrizioni/includes/trait-mi-portal-request-handlers.php', import.meta.url), 'utf8');

assert.match(model, /function stile_default/);
assert.match(model, /function stile_risolto/);
assert.match(model, /MI_Email_Style::resolve\( \$organization, \$group, \$event, \$media, \$contact, \$group_id \)/);
assert.match(model, /layout' => 'INSTITUTIONAL'/);
assert.match(model, /function componi_html_istituzionale/);
assert.match(model, /border-radius:50%/);
assert.match(model, /\$event_banner = .*<img src=.*alt=.*width="600"[^>]*height:auto/);
assert.match(model, /width="44"[^>]*height:auto[^>]*border:2px solid #ffffff;border-radius:50%;object-fit:cover/);
assert.match(model, /<td width="60" valign="top"[^>]*>.*\$logo/s);
assert.doesNotMatch(model, /background-repeat:no-repeat;">' \. \$logo/);
assert.match(model, /<strong>Quando:<\/strong>.*<br><strong>Dove:<\/strong>.*<br><strong>Stato:<\/strong>/s);
assert.doesNotMatch(model, /<strong>Codice iscrizione:<\/strong> \{\{ordine\.codice\}\}/);
assert.doesNotMatch(model, /<strong>Riferimenti dell’iscrizione:<\/strong>/);
assert.match(model, /function rimuovi_frase_riferimenti/);
assert.match(model, /function uniforma_grafica_corpo/);
assert.match(model, /Quando:\|Dove:\|Codice iscrizione:\|Stato:/);
assert.match(model, /\$settings\['html'\] = self::uniforma_grafica_corpo/);
assert.match(model, /uniforma_grafica_corpo\( self::testo_email_in_html/);
assert.match(model, /font-size:17px;line-height:1\.68/);
assert.match(readFileSync(new URL('../modulo-iscrizioni/includes/class-mi-public-balance.php', import.meta.url), 'utf8'), /font-size:17px;line-height:1\.68/);
assert.match(shipment, /crea_istantanea_pubblicazione_evento/);
assert.match(portal, /_mi_email_style/);
assert.match(portal, /group_email_identity_enabled/);
assert.match(model, /mi_email_event_banner_enabled/);
assert.match(portal, /function event_email_appearance_fields/);
assert.match(portal, /name="event_email_style_present"/);
assert.match(portal, /name="event_email_identity_enabled"/);
assert.match(portal, /name="event_email_colors_enabled"/);

console.log('Gerarchia grafica e separazione istituzionale verificate.');
