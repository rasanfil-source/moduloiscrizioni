$ErrorActionPreference = 'Stop'
$releaseVersion = '3.28.33'
$releaseRoot = (Resolve-Path -LiteralPath (Join-Path $PSScriptRoot '..')).Path
$releaseSource = Join-Path $releaseRoot 'wordpress-plugin/modulo-iscrizioni'
$releaseDist = Join-Path $releaseRoot 'dist'
$assetBuildDirectory = Join-Path $releaseRoot 'tools/asset-build'
foreach ($releaseNote in (Get-ChildItem -LiteralPath (Join-Path $releaseRoot 'docs') -Filter 'rilascio-*.md')) {
 if ($releaseNote.Name -match '^rilascio-(\d+\.\d+\.\d+)\.md$' -and [version]$Matches[1] -gt [version]$releaseVersion) { throw 'Una versione successiva e gia assegnata nelle note di rilascio.' }
}
foreach ($assignedFile in (Get-ChildItem -LiteralPath $releaseDist -File)) {
 if ($assignedFile.Name -match '^modulo-iscrizioni-(\d+\.\d+\.\d+)(?:-pubblico)?\.zip(?:\.sha256)?$' -and [version]$Matches[1] -ge [version]$releaseVersion) { throw 'Numero gia assegnato a un archivio o checksum.' }
}
$previousArchives = @(Get-ChildItem -LiteralPath $releaseDist -Filter '*.zip' | Get-FileHash -Algorithm SHA256)
foreach ($previous in $previousArchives) {
 if ([IO.Path]::GetFileName($previous.Path) -match '^modulo-iscrizioni-(\d+\.\d+\.\d+)(?:-pubblico)?\.zip$' -and [version]$Matches[1] -ge [version]$releaseVersion) { throw 'La versione deve superare tutti i pacchetti esistenti.' }
}
$notes = Get-Content -LiteralPath (Join-Path $releaseRoot "docs/rilascio-$releaseVersion.md") -Raw
if (!$notes.Contains($releaseVersion)) { throw 'Note di rilascio incoerenti.' }
$bootstrap = Get-Content -LiteralPath (Join-Path $releaseSource 'modulo-iscrizioni.php') -Raw
if ($bootstrap -notmatch ('Version:\s*' + [regex]::Escape($releaseVersion) + '\b') -or $bootstrap -notmatch "define\( 'MI_VERSION', '$([regex]::Escape($releaseVersion))' \)") { throw 'Versione plugin incoerente.' }
$workspaceSource = Join-Path $releaseDist "Codice-Workspace-Progetto-$releaseVersion.gs"
if (!(Test-Path -LiteralPath $workspaceSource)) {
 node (Join-Path $PSScriptRoot 'prepara-codice-workspace.mjs')
 if ($LASTEXITCODE -ne 0 -or !(Test-Path -LiteralPath $workspaceSource)) { throw 'Sorgente MODULI AUTONOMO non generato.' }
}
$workspaceHash = (Get-FileHash -LiteralPath $workspaceSource -Algorithm SHA256).Hash.ToLowerInvariant()
$workspaceChecksum = $workspaceSource + '.sha256'
if (Test-Path -LiteralPath $workspaceChecksum) {
 if ((Get-Content -LiteralPath $workspaceChecksum -Raw).Trim().Split(' ')[0] -ne $workspaceHash) { throw 'Checksum del sorgente MODULI AUTONOMO non valido.' }
} else {
 "$workspaceHash  $([IO.Path]::GetFileName($workspaceSource))" | Set-Content -LiteralPath $workspaceChecksum -Encoding utf8
}
Push-Location -LiteralPath $assetBuildDirectory
try {
 npm.cmd run build
 if ($LASTEXITCODE -ne 0) { throw 'Rigenerazione asset fallita.' }
} finally { Pop-Location }
node (Join-Path $PSScriptRoot 'asset-build/build.cjs') --check
if ($LASTEXITCODE -ne 0) { throw 'Asset non aggiornati.' }
$releaseFiles = @(Get-ChildItem -LiteralPath $releaseSource -Recurse -File -Force)
$targets = @(
 (Join-Path $releaseDist "modulo-iscrizioni-$releaseVersion.zip"),
 (Join-Path $releaseDist "modulo-iscrizioni-$releaseVersion-pubblico.zip")
)
$codeTextTarget = Join-Path $releaseDist "modulo-iscrizioni-$releaseVersion-pubblico-codice.txt"
$consentCodeTarget = Join-Path $releaseDist "Codice-consenso-eventi-simili-$releaseVersion.txt"
$auditPromptTarget = Join-Path $releaseDist "Prompt-audit-consenso-eventi-simili-$releaseVersion.txt"
foreach ($artifact in @($codeTextTarget, $consentCodeTarget, $auditPromptTarget)) {
 if (Test-Path -LiteralPath $artifact) { throw "Esportazione gia esistente: $artifact" }
}
foreach ($target in $targets) {
 if (Test-Path -LiteralPath $target) { throw "Archivio gia esistente: $target" }
 if (Test-Path -LiteralPath ($target + '.sha256')) { throw "Checksum gia esistente: $target.sha256" }
}
foreach ($public in @($false, $true)) {
 $suffix = if ($public) { '-pubblico' } else { '' }
 $destination = Join-Path $releaseDist "modulo-iscrizioni-$releaseVersion$suffix.zip"
 $selected = @($releaseFiles | Where-Object { !$public -or $_.Name -ne 'public-balance-config.json' })
 $archive = [IO.Compression.ZipFile]::Open($destination, [IO.Compression.ZipArchiveMode]::Create)
 try {
  foreach ($file in $selected) {
   $entryName = 'modulo-iscrizioni/' + [IO.Path]::GetRelativePath($releaseSource, $file.FullName).Replace('\','/')
   [IO.Compression.ZipFileExtensions]::CreateEntryFromFile($archive, $file.FullName, $entryName, [IO.Compression.CompressionLevel]::Optimal) | Out-Null
  }
 } finally { $archive.Dispose() }
 $archive = [IO.Compression.ZipFile]::OpenRead($destination)
 try {
  if ($archive.Entries.Count -ne $selected.Count) { throw 'Conteggio file errato.' }
  foreach ($file in $selected) {
   $entryName = 'modulo-iscrizioni/' + [IO.Path]::GetRelativePath($releaseSource, $file.FullName).Replace('\','/')
   $entry = $archive.GetEntry($entryName)
   if (!$entry) { throw "File mancante: $entryName" }
   $stream = $entry.Open()
   try { $actual = [Convert]::ToHexString([Security.Cryptography.SHA256]::HashData($stream)) }
   finally { $stream.Dispose() }
   if ($actual -ne (Get-FileHash -LiteralPath $file.FullName -Algorithm SHA256).Hash) { throw "Contenuto diverso: $entryName" }
  }
 } finally { $archive.Dispose() }
 $hash = (Get-FileHash -LiteralPath $destination -Algorithm SHA256).Hash.ToLowerInvariant()
 "$hash  $([IO.Path]::GetFileName($destination))" | Set-Content -LiteralPath ($destination + '.sha256') -Encoding utf8
 Write-Output "Verificato: $([IO.Path]::GetFileName($destination)), $($selected.Count) file."
}
foreach ($previous in $previousArchives) {
 if ((Get-FileHash -LiteralPath $previous.Path -Algorithm SHA256).Hash -ne $previous.Hash) { throw "Archivio precedente alterato: $($previous.Path)" }
}
$publicArchive = [IO.Compression.ZipFile]::OpenRead((Join-Path $releaseDist "modulo-iscrizioni-$releaseVersion-pubblico.zip"))
$codeText = [System.Text.StringBuilder]::new()
try {
 foreach ($entry in ($publicArchive.Entries | Sort-Object FullName)) {
  if ($entry.FullName -match '\.(php|js|css|json|md|txt|svg|xml)$') {
   [void]$codeText.AppendLine("===== $($entry.FullName) =====")
   $stream = $entry.Open()
   $reader = [IO.StreamReader]::new($stream, [Text.Encoding]::UTF8, $true)
   try { [void]$codeText.Append($reader.ReadToEnd()) }
   finally { $reader.Dispose(); $stream.Dispose() }
   [void]$codeText.AppendLine()
  }
 }
} finally { $publicArchive.Dispose() }
[IO.File]::WriteAllText($codeTextTarget, $codeText.ToString(), [Text.UTF8Encoding]::new($false))

$sections = @(
 @{ title = 'Interfaccia di iscrizione e messaggi'; files = @('wordpress-plugin/modulo-iscrizioni/includes/class-mi-shortcode.php','wordpress-plugin/modulo-iscrizioni/assets/public.js','wordpress-plugin/modulo-iscrizioni/assets/min/public.js','wordpress-plugin/modulo-iscrizioni/assets/portal-communications.js','wordpress-plugin/modulo-iscrizioni/assets/min/portal-communications.js','wordpress-plugin/modulo-iscrizioni/assets/min/manifest.json') },
 @{ title = 'Registrazione e foglio evento'; files = @('wordpress-plugin/modulo-iscrizioni/includes/class-mi-registration-service.php','workspace-apps-script/src/ProiezioneDiretta.gs') },
 @{ title = 'Bootstrap, schema e configurazione evento'; files = @('wordpress-plugin/modulo-iscrizioni/modulo-iscrizioni.php','wordpress-plugin/modulo-iscrizioni/includes/class-mi-activator.php','wordpress-plugin/modulo-iscrizioni/includes/class-mi-event-post-type.php') },
 @{ title = 'Rubrica dei contatti per gruppo'; files = @('wordpress-plugin/modulo-iscrizioni/includes/class-mi-group-contacts.php') },
 @{ title = 'API e sincronizzazione Google Workspace'; files = @('wordpress-plugin/modulo-iscrizioni/includes/class-mi-rest-controller.php','workspace-apps-script/src/WebApp.gs','workspace-apps-script/src/ContattiGruppo.gs') },
 @{ title = 'Portale, revoca e messaggi'; files = @('wordpress-plugin/modulo-iscrizioni/includes/class-mi-portal.php') },
 @{ title = "Coda e controllo del consenso fino all'invio"; files = @('wordpress-plugin/modulo-iscrizioni/includes/class-mi-spedizione-email.php') },
 @{ title = 'Modello email e istruzioni di revoca'; files = @('wordpress-plugin/modulo-iscrizioni/includes/class-mi-modello-email.php') }
)
if ($sections.Count -ne 8) { throw 'Il testo del codice deve contenere esattamente otto sezioni.' }
$bundle = [System.Text.StringBuilder]::new()
[void]$bundle.AppendLine("Codice completo - consenso a ricevere inviti a eventi simili - versione $releaseVersion")
[void]$bundle.AppendLine('Sorgenti integrali aggiornati per i percorsi indicati nelle otto sezioni.')
[void]$bundle.AppendLine()
for ($index = 0; $index -lt $sections.Count; $index++) {
 [void]$bundle.AppendLine(('=' * 78))
 [void]$bundle.AppendLine(($index + 1).ToString() + '. ' + $sections[$index].title)
 [void]$bundle.AppendLine(('=' * 78))
 [void]$bundle.AppendLine()
 foreach ($relativePath in $sections[$index].files) {
  $sourcePath = Join-Path $releaseRoot $relativePath
  if (!(Test-Path -LiteralPath $sourcePath -PathType Leaf)) { throw "Sorgente mancante: $relativePath" }
  [void]$bundle.AppendLine('--- FILE: ' + $relativePath + ' ---')
  [void]$bundle.Append((Get-Content -LiteralPath $sourcePath -Raw -Encoding utf8).TrimEnd("`r", "`n"))
  [void]$bundle.AppendLine()
  [void]$bundle.AppendLine()
 }
}
[IO.File]::WriteAllText($consentCodeTarget, $bundle.ToString(), [Text.UTF8Encoding]::new($false))

$auditPrompt = @'
Esegui un audit indipendente del consenso per ricevere inviti a eventi simili in MODULI AUTONOMO, senza modificare il codice né inviare messaggi o toccare dati reali.

Verifica che la scelta sia raccolta solo nelle nuove iscrizioni agli eventi configurati, resti facoltativa e sia registrata nel foglio evento come scelta storica. Quando la domanda è attiva, l’email del referente/primo iscritto deve essere richiesta nel modulo e dal backend; l’email non deve diventare obbligatoria per tutti i partecipanti.

Controlla concorrenza, retry e deduplicazione della rubrica autorevole per gruppo: email normalizzata, altrimenti cellulare normalizzato, nessun contatto senza recapito, nessuna fusione ambigua e un solo record per la stessa persona. Verifica che lo sheet di gruppo sia una proiezione aggiornata e protetta; una cancellazione o un errore permessi non deve cancellare l’identificativo o creare fogli duplicati.

Segui un invito dalla preparazione della coda all’invio reale. Prova doppie selezioni, iscrizioni ripetute con la stessa email, inviti già in coda e revoche concorrenti. Il link email deve mostrare la conferma in GET; soltanto la conferma esplicita può revocare, eliminare il contatto per quel gruppo e aggiornare lo sheet. Dopo la revoca nessun invito ancora da spedire deve partire.

Verifica permessi di amministratore, Gestore iscrizioni, Gestore gruppo assegnato e Gestore evento; gruppi cestinati, dati incompleti, recapiti invalidi, test email, anteprime, errori Workspace e migrazioni sulle installazioni esistenti. Esegui i test pertinenti e segnala difetti dimostrati separandoli dai rischi teorici. Per ogni rilievo indica file, scenario, impatto e prova; concludi con una matrice requisito/test/esito.
'@
[IO.File]::WriteAllText($auditPromptTarget, $auditPrompt.Trim() + "`n", [Text.UTF8Encoding]::new($false))

# Conserva gli ultimi cinque rilasci distribuiti: elimina solo gli artefatti 3.28.24 usciti dalla finestra.
$obsoleteFiles = @(
 (Join-Path $releaseDist 'modulo-iscrizioni-3.28.24.zip'),
 (Join-Path $releaseDist 'modulo-iscrizioni-3.28.24.zip.sha256'),
 (Join-Path $releaseDist 'modulo-iscrizioni-3.28.24-pubblico.zip'),
 (Join-Path $releaseDist 'modulo-iscrizioni-3.28.24-pubblico.zip.sha256'),
 (Join-Path $releaseDist 'modulo-iscrizioni-3.28.24-pubblico-codice.txt'),
 (Join-Path $releaseDist 'Codice-consenso-eventi-simili-3.28.24.txt'),
 (Join-Path $releaseDist 'Prompt-audit-consenso-eventi-simili-3.28.24.txt'),
 (Join-Path $releaseRoot 'tools/package-3.28.24.ps1'),
 (Join-Path $releaseRoot 'docs/rilascio-3.28.24.md')
)
foreach ($obsolete in $obsoleteFiles) {
 if (Test-Path -LiteralPath $obsolete -PathType Leaf) {
  $resolved = (Resolve-Path -LiteralPath $obsolete).Path
  if (!$resolved.StartsWith($releaseRoot, [StringComparison]::OrdinalIgnoreCase)) { throw "Percorso di pulizia fuori dal progetto: $resolved" }
  Remove-Item -LiteralPath $resolved -Force
 }
}

Write-Output "Verificati $($previousArchives.Count) archivi precedenti: tutti invariati."
