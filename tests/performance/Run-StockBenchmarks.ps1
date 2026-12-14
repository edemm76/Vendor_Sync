param(
    [string]$JMeterHome = (Join-Path $env:TEMP 'vendorsync-jmeter-tools/apache-jmeter-5.6.3'),
    [string]$Java = (Join-Path $env:JAVA_HOME 'bin/java.exe'),
    [string]$ResultsDirectory = 'results/run-01',
    [switch]$Resume
)

$ErrorActionPreference = 'Stop'
$jar = Join-Path $JMeterHome 'bin/ApacheJMeter.jar'
if (-not (Test-Path -LiteralPath $jar)) { throw 'Portable JMeter is unavailable.' }
$results = [IO.Path]::GetFullPath((Join-Path $PSScriptRoot $ResultsDirectory))
New-Item -ItemType Directory -Force -Path $results | Out-Null
$summary = @()
foreach ($case in @('TC11','TC13')) {
    $raw = Join-Path $results "$case-raw.jtl"
    $measured = Join-Path $results "$case-measured.jtl"
    $dashboard = Join-Path $results "$case-dashboard"
    if ((Test-Path $dashboard) -or (!$Resume -and ((Test-Path $raw) -or (Test-Path $measured)))) {
        throw "Existing evidence for $case will not be overwritten. Use a fresh results directory."
    }
    if (!(Test-Path $raw)) {
    $plan = Join-Path $PSScriptRoot "$case.jmx"
    $arguments = @('-Djava.awt.headless=true','-Xms128m','-Xmx512m','-jar',$jar,'-n','-t',$plan,'-l',$raw,'-j',(Join-Path $results "$case-jmeter.log"),
        '-Jjmeter.save.saveservice.output_format=csv','-Jjmeter.save.saveservice.print_field_names=true',
        '-Jjmeter.save.saveservice.assertion_results_failure_message=true','-Jsummariser.interval=10')
    Write-Output "Running ${case}: one user, exactly 100 measured requests, one warm-up, authenticated session."
    $ErrorActionPreference = 'Continue'
    & $Java @arguments 2>&1 | Tee-Object -FilePath (Join-Path $results "$case-terminal.txt")
    $code = $LASTEXITCODE
    $ErrorActionPreference = 'Stop'
    if ($code -ne 0) { throw "$case JMeter process failed: $code" }
    }
    $all = @(Import-Csv -LiteralPath $raw)
    $samples = @($all | Where-Object label -EQ $case)
    $setup = @($all | Where-Object label -NE $case)
    if ($samples.Count -ne 100) { throw "$case produced $($samples.Count) measured requests instead of 100. See preserved raw evidence." }
    if (@($setup | Where-Object success -NE 'true').Count -gt 0) { throw "$case authentication/warm-up failed. See raw evidence." }
    $lines = [IO.File]::ReadAllLines($raw)
    $selected = @($lines[0]) + @($lines | Where-Object { $_ -match "^\d+,\d+,$case," })
    if ($selected.Count -ne 101) { throw "Unexpected JTL format for $case" }
    [IO.File]::WriteAllLines($measured, [string[]]$selected, [Text.UTF8Encoding]::new($false))
    $ErrorActionPreference = 'Continue'
    & $Java '-Djava.awt.headless=true' '-Xms128m' '-Xmx512m' '-jar' $jar '-g' $measured '-o' $dashboard '-j' (Join-Path $results "$case-dashboard.log") '-Jaggregate_rpt_pct1=90' '-Jaggregate_rpt_pct2=95' '-Jaggregate_rpt_pct3=99' 2>&1 | Tee-Object -FilePath (Join-Path $results "$case-dashboard-terminal.txt")
    $code = $LASTEXITCODE
    $ErrorActionPreference = 'Stop'
    if ($code -ne 0) { throw "$case dashboard generation failed." }
    $stats = Get-Content -LiteralPath (Join-Path $dashboard 'statistics.json') -Raw | ConvertFrom-Json
    $metric = $stats.$case
    if (-not $metric) { throw "$case dashboard statistics are missing." }
    $failed = @($samples | Where-Object success -NE 'true').Count
    $summary += [pscustomobject]@{
        case = $case
        measured_requests = $samples.Count
        successful_requests = $samples.Count - $failed
        failed_requests = $failed
        p95_ms = $metric.pct2ResTime
        average_ms = $metric.meanResTime
        error_percent = $metric.errorPct
        throughput_requests_per_second = $metric.throughput
        minimum_ms = $metric.minResTime
        maximum_ms = $metric.maxResTime
        setup_and_warmup_samples = $setup.Count
        pass = ($failed -eq 0 -and $metric.pct2ResTime -le 2000)
    }
}
$json = $summary | ConvertTo-Json -Depth 5
[IO.File]::WriteAllText((Join-Path $results 'summary.json'), $json, [Text.UTF8Encoding]::new($false))
Write-Output $json
if (@($summary | Where-Object pass -EQ $false).Count -gt 0) { exit 1 }
