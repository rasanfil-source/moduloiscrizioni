# Modulo Iscrizioni

Modulo WordPress per configurare eventi, raccogliere iscrizioni e gestire partecipanti, servizi, presenze e pagamenti. WordPress e MySQL registrano i dati operativi; Google Apps Script prepara i fogli dei singoli eventi e gestisce le attività affidate a Google.

Versione del plugin: **3.29.14**.

## Architettura

- **WordPress e MySQL** gestiscono eventi, gruppi, autorizzazioni, iscrizioni, disponibilità, pagamenti e comunicazioni.
- **MODULI AUTONOMO**, il progetto Apps Script collegato a WordPress, aggiorna i fogli evento e restituisce al portale le modifiche operative confermate.
- **I fogli evento** presentano i dati dell'evento e consentono le modifiche operative previste dal portale.

Le richieste da WordPress ad Apps Script sono firmate e viaggiano su HTTPS. MySQL conserva il registro autorevole; i fogli sono viste operative aggiornabili. La risposta di Apps Script non dispone ancora di una firma verificata dal plugin.

## Funzioni

- Moduli pubblici per le iscrizioni, con capienza, tipologie, servizi e domande configurabili.
- Portale per la gestione di gruppi, eventi, persone, sistemazioni e presenze.
- Registro dei pagamenti e dei rimborsi, con importi calcolati in centesimi.
- Comunicazioni email con anteprima e coda gestita dal servizio di posta.
- Foglio operativo dedicato a ciascun evento, collegato ai dati di WordPress.
- Consultazione pubblica della prenotazione e del saldo tramite collegamento dedicato.

## Documentazione

- [Distribuzioni conservate: ultimi cinque rilasci](docs/distribuzioni-conservate.md)
- [Download delle release pubblicate](https://github.com/rasanfil-source/moduloiscrizioni/releases)
- [Rilascio 3.27.83: attesa passaggio senza casella aggiuntiva](docs/rilascio-3.27.83.md)
- [Rilascio 3.27.80: testi del viaggio e dei consensi](docs/rilascio-3.27.80.md)
- [Rilascio 3.27.79: domanda sui posti offerti al singolare e al plurale](docs/rilascio-3.27.79.md)
- [Rilascio 3.27.78: ordine delle scelte del viaggio](docs/rilascio-3.27.78.md)
- [Rilascio 3.27.77: scelta del viaggio più semplice nel modulo](docs/rilascio-3.27.77.md)
- [Gestione degli spostamenti](docs/SPOSTAMENTI.md)
- [Regole di assegnazione delle camere](docs/REGOLE_ASSEGNAZIONE_CAMERE.md)
- [Plugin WordPress](wordpress-plugin/modulo-iscrizioni/README.md)
- [Progetto Apps Script MODULI AUTONOMO](workspace-apps-script/README.md)
- [Architettura e flussi operativi](PROGETTO.md)
- [Schema dei dati](docs/SCHEMA_DATI.md)
- [Contratto dell'interfaccia](UX-CONTRACT.md) e [sistema grafico](DESIGN.md)
- [Icona del portale: asset, manifest, trasparenza e avvio PWA](docs/ICONA_PORTALE_E_PWA.md)
- [Manuale della segreteria](docs/manuale-segretario/Manuale_del_segretario.docx)
- [Sicurezza](SECURITY.md)

## Requisiti

Il plugin richiede WordPress 6.4 o successivo e PHP 7.4 o successivo. L'integrazione Google usa un progetto Apps Script autonomo, autorizzato dal suo proprietario e configurato con l'indirizzo del servizio WordPress.

## Verifica dei sorgenti

Su Windows, eseguire la verifica disponibile con PowerShell 7:

```powershell
pwsh.exe -NoLogo -NoProfile -Command "& ./tools/verify.ps1 -PhpPath .tmp/php-runtime/php.exe"
```

Per la sanitizzazione dei dati dimostrativi:

```powershell
pwsh.exe -NoLogo -NoProfile -Command "& ./tools/check-sanitization.ps1"
```

Usare identità e recapiti dimostrativi negli esempi e nelle prove.
