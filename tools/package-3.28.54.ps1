$ErrorActionPreference = 'Stop'
$releaseVersion = '3.28.54'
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
$partsArchiveTarget = Join-Path $releaseDist "Codice-consenso-eventi-simili-$releaseVersion-TXT-8-parti.zip"
$partTargets = @(1..8 | ForEach-Object { Join-Path $releaseDist ("Codice-consenso-eventi-simili-$releaseVersion-parte-{0:D2}.txt" -f $_) })
foreach ($artifact in @($codeTextTarget, $consentCodeTarget, $auditPromptTarget, $partsArchiveTarget) + $partTargets) {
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
$cleanBundle = ($bundle.ToString() -split "`r?`n" | ForEach-Object { $_.TrimEnd() }) -join "`n"
[IO.File]::WriteAllText($consentCodeTarget, $cleanBundle.TrimEnd() + "`n", [Text.UTF8Encoding]::new($false))

# Divide il testo integrale seguendo le otto sezioni e verifica che la ricomposizione sia identica.
$bundleText = [IO.File]::ReadAllText($consentCodeTarget, [Text.Encoding]::UTF8)
$sectionStarts = [regex]::Matches($bundleText, '(?m)^={78}\r?\n\d+\. ')
if ($sectionStarts.Count -ne 8) { throw 'Il codice integrale non contiene esattamente otto sezioni.' }
$partContents = [System.Collections.Generic.List[string]]::new()
for ($index = 0; $index -lt 8; $index++) {
 $start = if ($index -eq 0) { 0 } else { $sectionStarts[$index].Index }
 $end = if ($index -lt 7) { $sectionStarts[$index + 1].Index } else { $bundleText.Length }
 $partContents.Add($bundleText.Substring($start, $end - $start))
 [IO.File]::WriteAllText($partTargets[$index], $partContents[$index], [Text.UTF8Encoding]::new($false))
}
if (($partContents -join '') -cne $bundleText) { throw 'Le otto parti non ricompongono il testo integrale.' }
$partsArchive = [IO.Compression.ZipFile]::Open($partsArchiveTarget, [IO.Compression.ZipArchiveMode]::Create)
try {
 foreach ($part in $partTargets) { [IO.Compression.ZipFileExtensions]::CreateEntryFromFile($partsArchive, $part, [IO.Path]::GetFileName($part), [IO.Compression.CompressionLevel]::Optimal) | Out-Null }
} finally { $partsArchive.Dispose() }
$partsCheck = [IO.Compression.ZipFile]::OpenRead($partsArchiveTarget)
try { if ($partsCheck.Entries.Count -ne 8) { throw 'Il pacchetto del testo non contiene otto parti.' } }
finally { $partsCheck.Dispose() }

$auditPrompt = @'
Esegui un audit indipendente e in sola lettura della scelta di ricevere informazioni su eventi futuri in MODULI AUTONOMO. Non modificare codice, non usare dati reali e non inviare email.

Verifica che la scelta sia facoltativa e raccolta solo nelle nuove iscrizioni configurate; in quel caso l'email del referente deve essere obbligatoria nel modulo e nel backend. Controlla che la risposta storica resti nel foglio evento e che il database mantenga un solo contatto attivo per gruppo: email normalizzata, altrimenti cellulare normalizzato; nessun record senza recapito e nessuna fusione se l'identità è ambigua. Verifica esplicitamente la deduplicazione fra eventi dello stesso gruppo e la riparazione dello sheet di gruppo, protetto e privo di righe duplicate.

Prova la concorrenza con iscrizioni simultanee sullo stesso gruppo, richieste ripetute, email uguali su più eventi, fallback al cellulare, retry e revoca concorrente con il worker. Confronta il numero dei record prima e dopo per dimostrare la deduplicazione. Verifica anteprime e inviti già accodati. Segui un invito fino all'invio: il link deve chiedere conferma esplicita e, dopo la revoca, gli inviti non ancora spediti non devono partire. Simula scritture Google parziali, file mancanti o cestinati, timeout, gruppi eliminati, contatti invalidi o condivisi, account sospesi, campi mancanti, input incompleti, limiti superati e payload molto grandi; verifica transazioni, indici, idempotenza e recupero.

Verifica che amministratore e Gestore iscrizioni possano intervenire e che il Gestore gruppo operi solo sui gruppi assegnati; il Gestore evento non deve ottenere accesso generalizzato alla rubrica. Riporta soltanto difetti riproducibili, con file e righe, scenario, impatto, test eseguito ed eventuale lacuna di copertura; separa i requisiti intenzionali dai difetti e concludi con una matrice requisito/test/esito.
'@
[IO.File]::WriteAllText($auditPromptTarget, $auditPrompt.Trim() + "`n", [Text.UTF8Encoding]::new($false))

# Conserva gli ultimi cinque rilasci effettivamente distribuiti: 3.28.50, 3.28.51, 3.28.52, 3.28.53 e 3.28.54.
# 3.28.37 resta assegnata ma non è stata confezionata; non sostituisce un rilascio distribuito nella finestra.
$obsoleteFiles = @(
 (Join-Path $releaseDist 'modulo-iscrizioni-3.28.33.zip'),
 (Join-Path $releaseDist 'modulo-iscrizioni-3.28.33.zip.sha256'),
 (Join-Path $releaseDist 'modulo-iscrizioni-3.28.33-pubblico.zip'),
 (Join-Path $releaseDist 'modulo-iscrizioni-3.28.33-pubblico.zip.sha256'),
 (Join-Path $releaseDist 'modulo-iscrizioni-3.28.33-pubblico-codice.txt'),
 (Join-Path $releaseDist 'Codice-consenso-eventi-simili-3.28.33.txt'),
 (Join-Path $releaseDist 'Prompt-audit-consenso-eventi-simili-3.28.33.txt'),
 (Join-Path $releaseDist 'Codice-Workspace-Progetto-3.28.33.gs'),
 (Join-Path $releaseDist 'Codice-Workspace-Progetto-3.28.33.gs.sha256'),
 (Join-Path $releaseRoot 'tools/package-3.28.33.ps1'),
 (Join-Path $releaseRoot 'docs/rilascio-3.28.33.md'),
 (Join-Path $releaseDist 'modulo-iscrizioni-3.28.29.zip'),
 (Join-Path $releaseDist 'modulo-iscrizioni-3.28.29.zip.sha256'),
 (Join-Path $releaseDist 'modulo-iscrizioni-3.28.29-pubblico.zip'),
 (Join-Path $releaseDist 'modulo-iscrizioni-3.28.29-pubblico.zip.sha256'),
 (Join-Path $releaseDist 'modulo-iscrizioni-3.28.29-pubblico-codice.txt'),
 (Join-Path $releaseDist 'Codice-consenso-eventi-simili-3.28.29.txt'),
 (Join-Path $releaseDist 'Prompt-audit-consenso-eventi-simili-3.28.29.txt'),
 (Join-Path $releaseDist 'Codice-Workspace-Progetto-3.28.29.gs'),
 (Join-Path $releaseDist 'Codice-Workspace-Progetto-3.28.29.gs.sha256'),
(Join-Path $releaseDist 'modulo-iscrizioni-3.28.32.zip'),
(Join-Path $releaseDist 'modulo-iscrizioni-3.28.32.zip.sha256'),
(Join-Path $releaseDist 'modulo-iscrizioni-3.28.32-pubblico.zip'),
(Join-Path $releaseDist 'modulo-iscrizioni-3.28.32-pubblico.zip.sha256'),
(Join-Path $releaseDist 'modulo-iscrizioni-3.28.32-pubblico-codice.txt'),
(Join-Path $releaseDist 'Codice-consenso-eventi-simili-3.28.32.txt'),
(Join-Path $releaseDist 'Prompt-audit-consenso-eventi-simili-3.28.32.txt'),
(Join-Path $releaseDist 'Codice-Workspace-Progetto-3.28.32.gs'),
(Join-Path $releaseDist 'Codice-Workspace-Progetto-3.28.32.gs.sha256'),
(Join-Path $releaseRoot 'tools/package-3.28.32.ps1'),
(Join-Path $releaseRoot 'docs/rilascio-3.28.32.md'),
 (Join-Path $releaseRoot 'tools/package-3.28.29.ps1'),
 (Join-Path $releaseRoot 'docs/rilascio-3.28.29.md'),
 (Join-Path $releaseRoot 'docs/rilascio-3.28.26.md'),
 (Join-Path $releaseDist 'modulo-iscrizioni-3.28.35.zip'),
 (Join-Path $releaseDist 'modulo-iscrizioni-3.28.35.zip.sha256'),
 (Join-Path $releaseDist 'modulo-iscrizioni-3.28.35-pubblico.zip'),
 (Join-Path $releaseDist 'modulo-iscrizioni-3.28.35-pubblico.zip.sha256'),
 (Join-Path $releaseDist 'modulo-iscrizioni-3.28.35-pubblico-codice.txt'),
 (Join-Path $releaseDist 'Codice-consenso-eventi-simili-3.28.35.txt'),
 (Join-Path $releaseDist 'Prompt-audit-consenso-eventi-simili-3.28.35.txt'),
 (Join-Path $releaseDist 'Codice-Workspace-Progetto-3.28.35.gs'),
 (Join-Path $releaseDist 'Codice-Workspace-Progetto-3.28.35.gs.sha256'),
 (Join-Path $releaseRoot 'tools/package-3.28.35.ps1'),
 (Join-Path $releaseRoot 'docs/rilascio-3.28.35.md'), (Join-Path $releaseDist 'modulo-iscrizioni-3.28.36.zip'),
 (Join-Path $releaseDist 'modulo-iscrizioni-3.28.36.zip.sha256'),
 (Join-Path $releaseDist 'modulo-iscrizioni-3.28.36-pubblico.zip'),
 (Join-Path $releaseDist 'modulo-iscrizioni-3.28.36-pubblico.zip.sha256'),
 (Join-Path $releaseDist 'modulo-iscrizioni-3.28.36-pubblico-codice.txt'),
 (Join-Path $releaseDist 'Codice-consenso-eventi-simili-3.28.36.txt'),
 (Join-Path $releaseDist 'Prompt-audit-consenso-eventi-simili-3.28.36.txt'),
 (Join-Path $releaseDist 'Codice-Workspace-Progetto-3.28.36.gs'),
 (Join-Path $releaseDist 'Codice-Workspace-Progetto-3.28.36.gs.sha256'),
 (Join-Path $releaseRoot 'tools/package-3.28.36.ps1'),
 (Join-Path $releaseRoot 'docs/rilascio-3.28.36.md'), (Join-Path $releaseRoot 'docs/rilascio-3.28.27.md'),
 (Join-Path $releaseDist 'modulo-iscrizioni-3.28.38.zip'),
 (Join-Path $releaseDist 'modulo-iscrizioni-3.28.38.zip.sha256'),
 (Join-Path $releaseDist 'modulo-iscrizioni-3.28.38-pubblico.zip'),
 (Join-Path $releaseDist 'modulo-iscrizioni-3.28.38-pubblico.zip.sha256'),
 (Join-Path $releaseDist 'modulo-iscrizioni-3.28.38-pubblico-codice.txt'),
 (Join-Path $releaseDist 'Codice-consenso-eventi-simili-3.28.38.txt'),
 (Join-Path $releaseDist 'Prompt-audit-consenso-eventi-simili-3.28.38.txt'),
 (Join-Path $releaseDist 'Codice-Workspace-Progetto-3.28.38.gs'),
 (Join-Path $releaseDist 'Codice-Workspace-Progetto-3.28.38.gs.sha256'),
 (Join-Path $releaseRoot 'tools/package-3.28.38.ps1'),
 (Join-Path $releaseRoot 'docs/rilascio-3.28.38.md'),
 (Join-Path $releaseDist 'modulo-iscrizioni-3.28.41.zip'),
 (Join-Path $releaseDist 'modulo-iscrizioni-3.28.41.zip.sha256'),
 (Join-Path $releaseDist 'modulo-iscrizioni-3.28.41-pubblico.zip'),
 (Join-Path $releaseDist 'modulo-iscrizioni-3.28.41-pubblico.zip.sha256'),
 (Join-Path $releaseDist 'modulo-iscrizioni-3.28.41-pubblico-codice.txt'),
 (Join-Path $releaseDist 'Codice-consenso-eventi-simili-3.28.41.txt'),
 (Join-Path $releaseDist 'Codice-consenso-eventi-simili-3.28.41-TXT-8-parti.zip'),
 (Join-Path $releaseDist 'Prompt-audit-consenso-eventi-simili-3.28.41.txt'),
 (Join-Path $releaseDist 'Codice-Workspace-Progetto-3.28.41.gs'),
 (Join-Path $releaseDist 'Codice-Workspace-Progetto-3.28.41.gs.sha256'),
 (Join-Path $releaseRoot 'tools/package-3.28.41.ps1'),
 (Join-Path $releaseRoot 'docs/rilascio-3.28.41.md')
)
$obsoleteFiles += @(1..8 | ForEach-Object { Join-Path $releaseDist ("Codice-consenso-eventi-simili-3.28.41-parte-{0:D2}.txt" -f $_) })
$obsoleteFiles += @(
 (Join-Path $releaseDist 'modulo-iscrizioni-3.28.42.zip'),
 (Join-Path $releaseDist 'modulo-iscrizioni-3.28.42.zip.sha256'),
 (Join-Path $releaseDist 'modulo-iscrizioni-3.28.42-pubblico.zip'),
 (Join-Path $releaseDist 'modulo-iscrizioni-3.28.42-pubblico.zip.sha256'),
 (Join-Path $releaseDist 'modulo-iscrizioni-3.28.42-pubblico-codice.txt'),
 (Join-Path $releaseDist 'Codice-consenso-eventi-simili-3.28.42.txt'),
 (Join-Path $releaseDist 'Codice-consenso-eventi-simili-3.28.42-TXT-8-parti.zip'),
 (Join-Path $releaseDist 'Prompt-audit-consenso-eventi-simili-3.28.42.txt'),
 (Join-Path $releaseDist 'Codice-Workspace-Progetto-3.28.42.gs'),
 (Join-Path $releaseDist 'Codice-Workspace-Progetto-3.28.42.gs.sha256'),
 (Join-Path $releaseRoot 'tools/package-3.28.42.ps1'),
 (Join-Path $releaseRoot 'docs/rilascio-3.28.42.md')
)
$obsoleteFiles += @(1..8 | ForEach-Object { Join-Path $releaseDist ("Codice-consenso-eventi-simili-3.28.42-parte-{0:D2}.txt" -f $_) })
$obsoleteFiles += @(
 (Join-Path $releaseDist 'modulo-iscrizioni-3.28.43.zip'),
 (Join-Path $releaseDist 'modulo-iscrizioni-3.28.43.zip.sha256'),
 (Join-Path $releaseDist 'modulo-iscrizioni-3.28.43-pubblico.zip'),
 (Join-Path $releaseDist 'modulo-iscrizioni-3.28.43-pubblico.zip.sha256'),
 (Join-Path $releaseDist 'modulo-iscrizioni-3.28.43-pubblico-codice.txt'),
 (Join-Path $releaseDist 'Codice-consenso-eventi-simili-3.28.43.txt'),
 (Join-Path $releaseDist 'Codice-consenso-eventi-simili-3.28.43-TXT-8-parti.zip'),
 (Join-Path $releaseDist 'Prompt-audit-consenso-eventi-simili-3.28.43.txt'),
 (Join-Path $releaseDist 'Codice-Workspace-Progetto-3.28.43.gs'),
 (Join-Path $releaseDist 'Codice-Workspace-Progetto-3.28.43.gs.sha256'),
 (Join-Path $releaseRoot 'tools/package-3.28.43.ps1'),
 (Join-Path $releaseRoot 'docs/rilascio-3.28.43.md')
)
$obsoleteFiles += @(1..8 | ForEach-Object { Join-Path $releaseDist ("Codice-consenso-eventi-simili-3.28.43-parte-{0:D2}.txt" -f $_) })
$obsoleteFiles += @(
 (Join-Path $releaseDist 'modulo-iscrizioni-3.28.44.zip'),
 (Join-Path $releaseDist 'modulo-iscrizioni-3.28.44.zip.sha256'),
 (Join-Path $releaseDist 'modulo-iscrizioni-3.28.44-pubblico.zip'),
 (Join-Path $releaseDist 'modulo-iscrizioni-3.28.44-pubblico.zip.sha256'),
 (Join-Path $releaseDist 'modulo-iscrizioni-3.28.44-pubblico-codice.txt'),
 (Join-Path $releaseDist 'Codice-consenso-eventi-simili-3.28.44.txt'),
 (Join-Path $releaseDist 'Codice-consenso-eventi-simili-3.28.44-TXT-8-parti.zip'),
 (Join-Path $releaseDist 'Prompt-audit-consenso-eventi-simili-3.28.44.txt'),
 (Join-Path $releaseDist 'Codice-Workspace-Progetto-3.28.44.gs'),
 (Join-Path $releaseDist 'Codice-Workspace-Progetto-3.28.44.gs.sha256'),
 (Join-Path $releaseRoot 'tools/package-3.28.44.ps1'),
 (Join-Path $releaseRoot 'docs/rilascio-3.28.44.md')
)
$obsoleteFiles += @(1..8 | ForEach-Object { Join-Path $releaseDist ("Codice-consenso-eventi-simili-3.28.44-parte-{0:D2}.txt" -f $_) })
$obsoleteFiles += @(
 (Join-Path $releaseDist 'modulo-iscrizioni-3.28.45.zip'),
 (Join-Path $releaseDist 'modulo-iscrizioni-3.28.45.zip.sha256'),
 (Join-Path $releaseDist 'modulo-iscrizioni-3.28.45-pubblico.zip'),
 (Join-Path $releaseDist 'modulo-iscrizioni-3.28.45-pubblico.zip.sha256'),
 (Join-Path $releaseDist 'modulo-iscrizioni-3.28.45-pubblico-codice.txt'),
 (Join-Path $releaseDist 'Codice-consenso-eventi-simili-3.28.45.txt'),
 (Join-Path $releaseDist 'Codice-consenso-eventi-simili-3.28.45-TXT-8-parti.zip'),
 (Join-Path $releaseDist 'Prompt-audit-consenso-eventi-simili-3.28.45.txt'),
 (Join-Path $releaseDist 'Codice-Workspace-Progetto-3.28.45.gs'),
 (Join-Path $releaseDist 'Codice-Workspace-Progetto-3.28.45.gs.sha256'),
 (Join-Path $releaseRoot 'tools/package-3.28.45.ps1'),
 (Join-Path $releaseRoot 'docs/rilascio-3.28.45.md')
)
$obsoleteFiles += @(1..8 | ForEach-Object { Join-Path $releaseDist ("Codice-consenso-eventi-simili-3.28.45-parte-{0:D2}.txt" -f $_) })
$obsoleteFiles += @(
 (Join-Path $releaseDist 'modulo-iscrizioni-3.28.46.zip'),
 (Join-Path $releaseDist 'modulo-iscrizioni-3.28.46.zip.sha256'),
 (Join-Path $releaseDist 'modulo-iscrizioni-3.28.46-pubblico.zip'),
 (Join-Path $releaseDist 'modulo-iscrizioni-3.28.46-pubblico.zip.sha256'),
 (Join-Path $releaseDist 'modulo-iscrizioni-3.28.46-pubblico-codice.txt'),
 (Join-Path $releaseDist 'Codice-consenso-eventi-simili-3.28.46.txt'),
 (Join-Path $releaseDist 'Codice-consenso-eventi-simili-3.28.46-TXT-8-parti.zip'),
 (Join-Path $releaseDist 'Prompt-audit-consenso-eventi-simili-3.28.46.txt'),
 (Join-Path $releaseDist 'Codice-Workspace-Progetto-3.28.46.gs'),
 (Join-Path $releaseDist 'Codice-Workspace-Progetto-3.28.46.gs.sha256'),
 (Join-Path $releaseRoot 'tools/package-3.28.46.ps1'),
 (Join-Path $releaseRoot 'docs/rilascio-3.28.46.md')
)
$obsoleteFiles += @(1..8 | ForEach-Object { Join-Path $releaseDist ("Codice-consenso-eventi-simili-3.28.46-parte-{0:D2}.txt" -f $_) })
$obsoleteFiles += @(
 (Join-Path $releaseDist 'modulo-iscrizioni-3.28.47.zip'),
 (Join-Path $releaseDist 'modulo-iscrizioni-3.28.47.zip.sha256'),
 (Join-Path $releaseDist 'modulo-iscrizioni-3.28.47-pubblico.zip'),
 (Join-Path $releaseDist 'modulo-iscrizioni-3.28.47-pubblico.zip.sha256'),
 (Join-Path $releaseDist 'modulo-iscrizioni-3.28.47-pubblico-codice.txt'),
 (Join-Path $releaseDist 'Codice-consenso-eventi-simili-3.28.47.txt'),
 (Join-Path $releaseDist 'Codice-consenso-eventi-simili-3.28.47-TXT-8-parti.zip'),
 (Join-Path $releaseDist 'Prompt-audit-consenso-eventi-simili-3.28.47.txt'),
 (Join-Path $releaseDist 'Codice-Workspace-Progetto-3.28.47.gs'),
 (Join-Path $releaseDist 'Codice-Workspace-Progetto-3.28.47.gs.sha256'),
 (Join-Path $releaseRoot 'tools/package-3.28.47.ps1'),
 (Join-Path $releaseRoot 'docs/rilascio-3.28.47.md')
)
$obsoleteFiles += @(1..8 | ForEach-Object { Join-Path $releaseDist ("Codice-consenso-eventi-simili-3.28.47-parte-{0:D2}.txt" -f $_) })
foreach ($obsoleteVersion in @('3.28.24', '3.28.25', '3.28.28', '3.28.29')) {
 $obsoleteFiles += @(
  (Join-Path $releaseDist "modulo-iscrizioni-$obsoleteVersion.zip"),
  (Join-Path $releaseDist "modulo-iscrizioni-$obsoleteVersion.zip.sha256"),
  (Join-Path $releaseDist "modulo-iscrizioni-$obsoleteVersion-pubblico.zip"),
  (Join-Path $releaseDist "modulo-iscrizioni-$obsoleteVersion-pubblico.zip.sha256"),
  (Join-Path $releaseDist "modulo-iscrizioni-$obsoleteVersion-pubblico-codice.txt"),
  (Join-Path $releaseDist "Codice-consenso-eventi-simili-$obsoleteVersion.txt"),
  (Join-Path $releaseDist "Codice-consenso-eventi-simili-$obsoleteVersion-TXT-8-parti.zip"),
  (Join-Path $releaseDist "Prompt-audit-consenso-eventi-simili-$obsoleteVersion.txt"),
  (Join-Path $releaseDist "Codice-Workspace-Progetto-$obsoleteVersion.gs"),
  (Join-Path $releaseDist "Codice-Workspace-Progetto-$obsoleteVersion.gs.sha256"),
  (Join-Path $releaseRoot "tools/package-$obsoleteVersion.ps1"),
  (Join-Path $releaseRoot "docs/rilascio-$obsoleteVersion.md")
 )
 $obsoleteFiles += @(1..8 | ForEach-Object { Join-Path $releaseDist ("Codice-consenso-eventi-simili-$obsoleteVersion-parte-{0:D2}.txt" -f $_) })
}
$obsoleteFiles += @(
 (Join-Path $releaseDist 'modulo-iscrizioni-3.28.48.zip'),
 (Join-Path $releaseDist 'modulo-iscrizioni-3.28.48.zip.sha256'),
 (Join-Path $releaseDist 'modulo-iscrizioni-3.28.48-pubblico.zip'),
 (Join-Path $releaseDist 'modulo-iscrizioni-3.28.48-pubblico.zip.sha256'),
 (Join-Path $releaseDist 'modulo-iscrizioni-3.28.48-pubblico-codice.txt'),
 (Join-Path $releaseDist 'Codice-consenso-eventi-simili-3.28.48.txt'),
 (Join-Path $releaseDist 'Codice-consenso-eventi-simili-3.28.48-TXT-8-parti.zip'),
 (Join-Path $releaseDist 'Prompt-audit-consenso-eventi-simili-3.28.48.txt'),
 (Join-Path $releaseDist 'Codice-Workspace-Progetto-3.28.48.gs'),
 (Join-Path $releaseDist 'Codice-Workspace-Progetto-3.28.48.gs.sha256'),
 (Join-Path $releaseRoot 'tools/package-3.28.48.ps1'),
 (Join-Path $releaseRoot 'docs/rilascio-3.28.48.md')
)
$obsoleteFiles += @(1..8 | ForEach-Object { Join-Path $releaseDist ("Codice-consenso-eventi-simili-3.28.48-parte-{0:D2}.txt" -f $_) })
$obsoleteFiles += @(
 (Join-Path $releaseDist 'modulo-iscrizioni-3.28.49.zip'),
 (Join-Path $releaseDist 'modulo-iscrizioni-3.28.49.zip.sha256'),
 (Join-Path $releaseDist 'modulo-iscrizioni-3.28.49-pubblico.zip'),
 (Join-Path $releaseDist 'modulo-iscrizioni-3.28.49-pubblico.zip.sha256'),
 (Join-Path $releaseDist 'modulo-iscrizioni-3.28.49-pubblico-codice.txt'),
 (Join-Path $releaseDist 'Codice-consenso-eventi-simili-3.28.49.txt'),
 (Join-Path $releaseDist 'Codice-consenso-eventi-simili-3.28.49-TXT-8-parti.zip'),
 (Join-Path $releaseDist 'Prompt-audit-consenso-eventi-simili-3.28.49.txt'),
 (Join-Path $releaseDist 'Codice-Workspace-Progetto-3.28.49.gs'),
 (Join-Path $releaseDist 'Codice-Workspace-Progetto-3.28.49.gs.sha256'),
 (Join-Path $releaseRoot 'tools/package-3.28.49.ps1'),
 (Join-Path $releaseRoot 'docs/rilascio-3.28.49.md')
)
$obsoleteFiles += @(1..8 | ForEach-Object { Join-Path $releaseDist ("Codice-consenso-eventi-simili-3.28.49-parte-{0:D2}.txt" -f $_) })
foreach ($obsolete in $obsoleteFiles) {
 if (Test-Path -LiteralPath $obsolete -PathType Leaf) {
  $resolved = (Resolve-Path -LiteralPath $obsolete).Path
  if (!$resolved.StartsWith($releaseRoot, [StringComparison]::OrdinalIgnoreCase)) { throw "Percorso di pulizia fuori dal progetto: $resolved" }
  Remove-Item -LiteralPath $resolved -Force
 }
}

Write-Output "Verificati $($previousArchives.Count) archivi precedenti: tutti invariati."
