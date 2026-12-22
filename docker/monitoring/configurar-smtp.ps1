param(
    [Parameter(Mandatory)][string]$SmtpHost,
    [Parameter(Mandatory)][ValidateRange(1, 65535)][int]$Port,
    [Parameter(Mandatory)][string]$From,
    [Parameter(Mandatory)][string[]]$To,
    [string]$Username,
    [string]$PasswordFile
)

$ErrorActionPreference = 'Stop'

if ($SmtpHost -notmatch '^[a-zA-Z0-9.-]+$') {
    throw 'Informe apenas o nome do servidor SMTP.'
}
foreach ($address in @($From) + $To) {
    $parsed = [System.Net.Mail.MailAddress]::new($address)
    if ($parsed.Address -ne $address) {
        throw 'Informe somente endereços de e-mail.'
    }
}

$email = @{
    to = $To -join ','
    from = $From
    smarthost = "${SmtpHost}:$Port"
    require_tls = $true
    tls_config = @{ min_version = 'TLS12' }
    send_resolved = $true
    headers = @{
        Subject = 'LoteCheck {{ .Status | toUpper }} - {{ .CommonLabels.ambiente }} - {{ .CommonLabels.alertname }}'
    }
    text = '{{ range .Alerts }}{{ .Status | toUpper }} - {{ .Annotations.summary }}{{ "\n" }}{{ .Annotations.description }}{{ "\n" }}{{ end }}'
}

if ($Username) {
    if (-not $PasswordFile -or -not (Test-Path -LiteralPath $PasswordFile -PathType Leaf)) {
        throw 'Informe o arquivo local que contém a senha do SMTP.'
    }
    $email.auth_username = $Username
    $email.auth_password_file = '/run/secrets/lotecheck_smtp_password'
    $env:LOTECHECK_ALERT_SMTP_PASSWORD_FILE = (Resolve-Path -LiteralPath $PasswordFile).Path
}

$config = @{
    route = @{
        receiver = 'email'
        group_by = @('ambiente', 'alertname')
        group_wait = '10s'
        group_interval = '30s'
        repeat_interval = '4h'
    }
    receivers = @(@{ name = 'email'; email_configs = @($email) })
}

$localDirectory = Join-Path $PSScriptRoot 'local'
New-Item -ItemType Directory -Path $localDirectory -Force | Out-Null
$configPath = Join-Path $localDirectory 'alertmanager-email.yml'
[IO.File]::WriteAllText($configPath, ($config | ConvertTo-Json -Depth 12))
$env:LOTECHECK_ALERT_CONFIG_FILE = $configPath

Write-Output "Configuração SMTP gravada em $configPath"
