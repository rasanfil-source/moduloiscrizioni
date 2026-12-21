$ErrorActionPreference = 'Stop'
$releaseVersion = '3.29.54'
$releaseRoot = (Resolve-Path -LiteralPath (Join-Path $PSScriptRoot '..')).Path
$releaseSource = Join-Path $releaseRoot 'wordpress-plugin/modulo-iscrizioni'
$releaseDist = Join-Path $releaseRoot 'dist'
$assetBuildDirectory = Join-Path $releaseRoot 'tools/asset-build'

foreach ($releaseNote in Get-ChildItem -LiteralPath (Join-Path $releaseRoot 'docs') -Filter 'rilascio-*.md') {
 if ($releaseNote.Name -match '^rilascio-(\d+\.\d+\.\d+)\.md$' -and [version]$Matches[1] -gt [version]$releaseVersion) { throw 'Una versione successiva è già assegnata nelle note di rilascio.' }
}
foreach ($assignedFile in Get-ChildItem -LiteralPath $releaseDist -File) {
 if ($assignedFile.Name -match '^modulo-iscrizioni-(\d+\.\d+\.\d+)(?:-pubblico)?\.zip(?:\.sha256)?$' -and [version]$Matches[1] -ge [version]$releaseVersion) { throw 'Numero già assegnato a un archivio o checksum.' }
}

$notesPath = Join-Path $releaseRoot "docs/rilascio-$releaseVersion.md"
if (!(Test-Path -LiteralPath $notesPath -PathType Leaf)) { throw 'Note di rilascio mancanti.' }
$notes = Get-Content -LiteralPath $notesPath -Raw
if (!$notes.Contains($releaseVersion)) { throw 'Note di rilascio incoerenti.' }
$bootstrap = Get-Content -LiteralPath (Join-Path $releaseSource 'modulo-iscrizioni.php') -Raw
if ($bootstrap -notmatch ('Version:\s*' + [regex]::Escape($releaseVersion) + '\b') -or $bootstrap -notmatch "define\( 'MI_VERSION', '$([regex]::Escape($releaseVersion))' \)") { throw 'Versione plugin incoerente.' }

$previousArchives = @(Get-ChildItem -LiteralPath $releaseDist -Filter 'modulo-iscrizioni-*.zip' -File | Get-FileHash -Algorithm SHA256)
node (Join-Path $releaseSource 'tools/build-mi-management.cjs') --check
if ($LASTEXITCODE -ne 0) { throw 'Sorgenti di gestione non allineati con portal-management.js.' }
node (Join-Path $PSScriptRoot 'asset-build/build.cjs') --check
if ($LASTEXITCODE -ne 0) {
 Push-Location -LiteralPath $assetBuildDirectory
 try {
  npm.cmd run build
  if ($LASTEXITCODE -ne 0) { throw 'Rigenerazione asset fallita.' }
 } finally { Pop-Location }
 node (Join-Path $PSScriptRoot 'asset-build/build.cjs') --check
 if ($LASTEXITCODE -ne 0) { throw 'Asset non aggiornati.' }
}

$releaseFiles = @(Get-ChildItem -LiteralPath $releaseSource -Recurse -File -Force | Where-Object {
 [IO.Path]::GetRelativePath($releaseSource, $_.FullName).Replace('\','/') -notmatch '^(src|tools|tests)/'
})
$targets = @(
 (Join-Path $releaseDist "modulo-iscrizioni-$releaseVersion.zip"),
 (Join-Path $releaseDist "modulo-iscrizioni-$releaseVersion-pubblico.zip")
)
$codeTextTarget = Join-Path $releaseDist "modulo-iscrizioni-$releaseVersion-pubblico-codice.txt"
$codePartTargets = @(1..8 | ForEach-Object { Join-Path $releaseDist ("modulo-iscrizioni-$releaseVersion-pubblico-codice-parte-{0:D2}.txt" -f $_) })
foreach ($codeTarget in @($codeTextTarget) + $codePartTargets) {
 if (Test-Path -LiteralPath $codeTarget) { throw "Esportazione già esistente: $codeTarget" }
}
foreach ($target in $targets) {
 if (Test-Path -LiteralPath $target) { throw "Archivio già esistente: $target" }
 if (Test-Path -LiteralPath ($target + '.sha256')) { throw "Checksum già esistente: $target.sha256" }
}
if (!(Test-Path -LiteralPath (Join-Path $releaseSource 'public-balance-config.json') -PathType Leaf)) { throw 'Configurazione saldo pubblico mancante.' }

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
Write-Output "Verificati $($previousArchives.Count) archivi precedenti: tutti invariati."

$publicArchive = [IO.Compression.ZipFile]::OpenRead((Join-Path $releaseDist "modulo-iscrizioni-$releaseVersion-pubblico.zip"))
$codeBlocks = [System.Collections.Generic.List[string]]::new()
$utf8 = [System.Text.UTF8Encoding]::new($false)
try {
 foreach ($entry in ($publicArchive.Entries | Sort-Object FullName)) {
  if ($entry.FullName -match '\.(php|js|css|json|md|txt|svg|xml)$') {
   $stream = $entry.Open()
   $reader = [IO.StreamReader]::new($stream, [Text.Encoding]::UTF8, $true)
   try { $source = $reader.ReadToEnd() }
   finally { $reader.Dispose(); $stream.Dispose() }
   $source = $source -replace '\r\n?', "`n"
   $codeBlocks.Add("===== $($entry.FullName) =====`n$($source.TrimEnd())`n`n")
  }
 }
} finally { $publicArchive.Dispose() }
if ($codeBlocks.Count -lt 8) { throw 'Sorgenti insufficienti per creare otto parti.' }
$codeText = $codeBlocks -join ''
[IO.File]::WriteAllText($codeTextTarget, $codeText, $utf8)

$partIndex = 0
$remainingBytes = $utf8.GetByteCount($codeText)
$partContents = [System.Collections.Generic.List[string]]::new()
for ($part = 0; $part -lt 8; $part++) {
 $partsRemaining = 8 - $part
 $targetBytes = [Math]::Ceiling($remainingBytes / $partsRemaining)
 $partBuilder = [System.Text.StringBuilder]::new()
 $partBytes = 0
 while ($partIndex -lt $codeBlocks.Count) {
  $block = $codeBlocks[$partIndex]
  $blockBytes = $utf8.GetByteCount($block)
  $blocksRemaining = $codeBlocks.Count - $partIndex
  if ($part -lt 7 -and $partBytes -gt 0 -and $blocksRemaining -gt $partsRemaining -and [Math]::Abs($partBytes - $targetBytes) -le [Math]::Abs($partBytes + $blockBytes - $targetBytes)) { break }
  [void]$partBuilder.Append($block)
  $partBytes += $blockBytes
  $partIndex++
 }
 if ($partBuilder.Length -eq 0) { throw 'Una parte del codice sarebbe vuota.' }
 $partContents.Add($partBuilder.ToString())
 $partPath = $codePartTargets[$part]
 [IO.File]::WriteAllText($partPath, $partBuilder.ToString(), $utf8)
 $remainingBytes -= $partBytes
}
if ($partIndex -ne $codeBlocks.Count -or ($partContents -join '') -cne $codeText) { throw 'Le otto parti non ricompongono il testo integrale.' }
Write-Output "Esportato codice pubblico in un testo completo e otto parti: $($codeBlocks.Count) file sorgente."
