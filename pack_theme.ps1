$ErrorActionPreference = 'Stop'
$src = 'C:\Rameez Website Project\rameez-portfolio'
$zip = 'C:\Rameez Website Project\rameez-portfolio-theme-clean.zip'
$items = @(
  'style.css','theme.json','index.php','functions.php','screenshot.png',
  'templates','parts','patterns','assets','Rameez Assets','home-page.json','all-work-page.json','portfolio-data.json'
)
$paths = @()
foreach ($i in $items) {
  $p = Join-Path $src $i
  if (Test-Path -LiteralPath $p) { $paths += $p }
}
if (Test-Path -LiteralPath $zip) { Remove-Item -LiteralPath $zip -Force }
Compress-Archive -LiteralPath $paths -DestinationPath $zip -Force
Write-Output ("Created clean theme archive at: " + $zip)