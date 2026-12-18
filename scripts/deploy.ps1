[CmdletBinding()]
param(
    [string]$Version = 'v1.0.0',
    [string]$Registry = 'registry-172.22.21.115.sslip.io/dad-group-36',
    [string]$WebHost = 'web-dad-group-36-172.22.21.253.sslip.io',
    [switch]$SkipBuild,
    [switch]$SkipPush
)

$ErrorActionPreference = 'Stop'

function Write-Step([string]$Message) {
    Write-Host "`n== $Message" -ForegroundColor Cyan
}

function Fail([string]$Message) {
    Write-Host "ERROR: $Message" -ForegroundColor Red
    exit 1
}

function Test-TcpPort([string]$TargetHost, [int]$Port, [int]$TimeoutMs = 3000) {
    $client = [System.Net.Sockets.TcpClient]::new()
    try {
        $task = $client.ConnectAsync($TargetHost, $Port)
        return $task.Wait($TimeoutMs) -and $client.Connected
    }
    catch {
        return $false
    }
    finally {
        $client.Dispose()
    }
}

$repoRoot = Split-Path -Parent $PSScriptRoot
Set-Location $repoRoot

Write-Step 'Checking kubectl connectivity'
kubectl get pods --request-timeout=10s | Out-Null
if ($LASTEXITCODE -ne 0) {
    Fail 'kubectl cannot reach the cluster. Connect to the ESTG VPN (eduvpn.estgl.ipv.pt) or the school network.'
}

Write-Step "Checking registry $Registry"
if (-not (Test-TcpPort -TargetHost 'registry-172.22.21.115.sslip.io' -Port 443)) {
    Fail 'Registry is not reachable on 443. Check the VPN and the Docker insecure-registries setting.'
}

$images = @(
    @{ Name = 'api'; Context = './api'; Deployment = 'dad-api'; Container = 'api' },
    @{ Name = 'ws'; Context = './websockets'; Deployment = 'dad-websockets'; Container = 'websockets' },
    @{ Name = 'web'; Context = './frontend'; Deployment = 'dad-frontend'; Container = 'frontend' }
)

if (-not $SkipBuild) {
    foreach ($image in $images) {
        Write-Step "Building $Registry/$($image.Name):$Version"
        docker build -t "$Registry/$($image.Name):$Version" --platform linux/amd64 $image.Context
        if ($LASTEXITCODE -ne 0) { Fail "Build failed for $($image.Name)" }
    }
}

if (-not $SkipPush) {
    foreach ($image in $images) {
        Write-Step "Pushing $Registry/$($image.Name):$Version"
        docker push "$Registry/$($image.Name):$Version"
        if ($LASTEXITCODE -ne 0) { Fail "Push failed for $($image.Name)" }
    }
}

Write-Step 'Applying Kubernetes resources'
if (-not (Test-Path 'k8s/01-secret.yaml')) {
    Fail 'k8s/01-secret.yaml is missing. Copy k8s/01-secret.example and fill in APP_KEY.'
}

kubectl apply -f k8s/01-secret.yaml
kubectl apply -f k8s/02-pvc.yaml
kubectl apply -f k8s/10-api.yaml
kubectl apply -f k8s/20-websockets.yaml
kubectl apply -f k8s/30-frontend.yaml
kubectl apply -f k8s/40-ingress.yaml
kubectl apply -f k8s/50-sqlite-backup.yaml
if ($LASTEXITCODE -ne 0) { Fail 'kubectl apply failed.' }

foreach ($image in $images) {
    kubectl -n dad-group-36 set image "deploy/$($image.Deployment)" "$($image.Container)=$Registry/$($image.Name):$Version" | Out-Null
}

# Keep the nightly backup CronJob on the same application image.
kubectl -n dad-group-36 set image 'cronjob/dad-sqlite-backup' "backup=$Registry/api:$Version" | Out-Null

Write-Step 'Waiting for the rollouts'
foreach ($image in $images) {
    kubectl -n dad-group-36 rollout status "deploy/$($image.Deployment)" --timeout=180s
    if ($LASTEXITCODE -ne 0) {
        kubectl -n dad-group-36 get pods
        Fail "Rollout failed for $($image.Deployment). Check: kubectl -n dad-group-36 logs deploy/$($image.Deployment)"
    }
}

Write-Step 'Current resources'
kubectl -n dad-group-36 get pods,svc,ingress,pvc

Write-Step 'Smoke test'
Start-Sleep -Seconds 5
$baseUrl = "http://$WebHost"
try {
    $metadata = Invoke-RestMethod -Uri "$baseUrl/api/metadata" -Headers @{ Accept = 'application/json' } -TimeoutSec 20
    Write-Host "metadata: $($metadata.name) v$($metadata.version)" -ForegroundColor Green
}
catch {
    Write-Host "WARNING: /api/metadata failed: $($_.Exception.Message)" -ForegroundColor Yellow
    Write-Host 'The ingress may need a few seconds to pick up the pods.'
}

Write-Host @"

Deployment finished.
  App:      $baseUrl
  Login:    test@example.com / password
  Metadata: $baseUrl/api/metadata
  Echo:     $baseUrl/about
"@ -ForegroundColor Green
