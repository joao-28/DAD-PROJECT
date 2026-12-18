# Kubernetes deployment

Baseline deployment for the ESTG Kubernetes cluster (namespace `dad-group-36`):
Laravel API, Socket.IO server, Vue SPA and a SQLite database on a
PersistentVolumeClaim.

Everything is reachable through a single host, so the SPA keeps using relative
paths (`/api`, `/socket.io`). CORS is therefore not needed for the app itself;
it is nevertheless restricted to the configured origins instead of `*`, and the
Socket.IO server only accepts the same configured origin.

```
http://web-dad-group-36-172.22.21.253.sslip.io
```

## 1. Prerequisites

- ESTG VPN or school network (the cluster is on the private network
  `172.22.21.253`; without VPN or the school network `kubectl` cannot connect).
- `~/.kube/config` with the credentials received by email.
- `kubectl` installed (`kubectl get pods` must answer).
- Docker Desktop running.

Check the connection:

```sh
kubectl get pods
kubectl auth can-i --list
```

## 2. Registry

The internal registry is `registry-172.22.21.115.sslip.io`.

Verified on 16 Nov 2026: it serves **HTTPS on port 443 with a self-signed
certificate**; port 80 refuses connections. The original tutorial (HTTP on
port 80) is outdated. Because the certificate is not trusted by the machine and
the registry is anonymous (no `WWW-Authenticate`), Docker must still be told it
is insecure.

Docker Desktop -> Settings -> Docker Engine, add:

```json
"insecure-registries": ["registry-172.22.21.115.sslip.io"]
```

Then apply and restart. Verify with:

```sh
docker info --format '{{json .RegistryConfig.IndexConfigs}}'
```

The entry must show `"Secure":false` for `registry-172.22.21.115.sslip.io`.
Note that `RegistryConfig.InsecureRegistryCIDRs` only lists localhost ranges
and is not a useful check.

## 3. Build and push the images

Images are versioned: Kubernetes only pulls a new image when the tag changes.
Bump the tag (`v1.0.0` -> `v1.0.1`, ...) on every redeploy and update the
`image:` fields in the manifests.

```powershell
$REGISTRY = "registry-172.22.21.115.sslip.io/dad-group-36"
$VERSION  = "v1.0.1"

docker build -t "$REGISTRY/api:$VERSION" --platform linux/amd64 ./api
docker build -t "$REGISTRY/ws:$VERSION" --platform linux/amd64 ./websockets
docker build -t "$REGISTRY/web:$VERSION" --platform linux/amd64 ./frontend

docker push "$REGISTRY/api:$VERSION"
docker push "$REGISTRY/ws:$VERSION"
docker push "$REGISTRY/web:$VERSION"
```

The frontend is built with relative URLs (`VITE_API_BASE_URL=/api`), which is
the default in `frontend/Dockerfile`.

## 4. Create the secret

Generate an application key:

```powershell
cd api
php artisan key:generate --show
```

Copy the example and fill in the key and host:

```powershell
Copy-Item k8s/01-secret.example k8s/01-secret.yaml
```

`k8s/01-secret.yaml` is git-ignored and must never be committed. Use the same
host as the ingress rule in `APP_URL`.

The wallet uses the external payment gateway described in Annex A. The API
defaults to `https://dad-payments-api.vercel.app` when `PAYMENT_GATEWAY_URL` is
missing or empty; set it explicitly in the secret if a different gateway is
needed. `INTERNAL_API_TOKEN` is the shared secret between the API and the
WebSocket service: the Node server sends it in the `X-Internal-Token` header when
it reports a finished game to `POST /api/internal/games/{id}/finish`. Use any long
random string (for example `-join ((1..64) | % { '{0:x}' -f (Get-Random -Maximum 16) })`
in PowerShell) and keep it identical on both deployments.

Alternatively create it directly:

```sh
kubectl -n dad-group-36 create secret generic dad-secrets \
  --from-literal=APP_NAME="DAD Checkers" \
  --from-literal=APP_ENV=production \
  --from-literal=APP_DEBUG=false \
  --from-literal=APP_KEY="base64:..." \
  --from-literal=APP_URL="http://web-dad-group-36-172.22.21.253.sslip.io" \
  --from-literal=LOG_CHANNEL=stderr \
  --from-literal=LOG_LEVEL=info \
  --from-literal=DB_CONNECTION=sqlite \
  --from-literal=DB_DATABASE=/data/database.sqlite \
  --from-literal=SESSION_DRIVER=database \
  --from-literal=CACHE_STORE=database \
  --from-literal=QUEUE_CONNECTION=database \
  --from-literal=CORS_ALLOWED_ORIGINS="http://web-dad-group-36-172.22.21.253.sslip.io" \
  --from-literal=CORS_ORIGIN="http://web-dad-group-36-172.22.21.253.sslip.io" \
  --from-literal=SANCTUM_EXPIRATION=10080 \
  --from-literal=PAYMENT_GATEWAY_URL="https://dad-payments-api.vercel.app" \
  --from-literal=INTERNAL_API_TOKEN="<random-token>"
```

## 5. Apply the manifests

The namespace already exists and is provided by the course, so there is no
namespace manifest. Apply the rest in this order:

```sh
kubectl apply -f k8s/01-secret.yaml
kubectl apply -f k8s/02-pvc.yaml
kubectl apply -f k8s/10-api.yaml
kubectl apply -f k8s/20-websockets.yaml
kubectl apply -f k8s/30-frontend.yaml
kubectl apply -f k8s/40-ingress.yaml
kubectl apply -f k8s/50-sqlite-backup.yaml
```

`kubectl apply -f k8s/` also works: `01-secret.example` has no `.yaml`
extension so it is not applied.

Watch the rollout:

```sh
kubectl -n dad-group-36 get pods -w
kubectl -n dad-group-36 rollout status deploy/dad-api
kubectl -n dad-group-36 rollout status deploy/dad-websockets
kubectl -n dad-group-36 rollout status deploy/dad-frontend
```

## 5.1 One-command deploy

`scripts/deploy.ps1` checks connectivity, builds, pushes, applies the manifests,
waits for the rollouts and smoke-tests the API:

```powershell
./scripts/deploy.ps1 -Version v1.0.1
```

Reuse already built images with `-SkipBuild`, or already pushed images with
`-SkipPush`.

Tags currently running in `dad-group-36`:

| Image | Tag |
|---|---|
| `api` | `v1.4.1` |
| `ws` | `v1.4.1` |
| `web` | `v1.4.1` |

`v1.0.1` only adds a middleware (`ForceJsonResponse`) that forces JSON
negotiation on `/api/*`, so a request without an `Accept` header returns `401`
instead of `500`. To roll out a single service without touching the others:

```powershell
kubectl -n dad-group-36 set image deploy/dad-api api=registry-172.22.21.115.sslip.io/dad-group-36/api:v1.0.1
kubectl -n dad-group-36 rollout status deploy/dad-api
```

## 6. Database and seed

The API entrypoint creates `/data/database.sqlite` on the PVC, runs
`php artisan migrate --force` and seeds once per volume (`RUN_SEED=true`,
guarded by the `/data/.seeded` marker). The seeder is idempotent
(`firstOrCreate`), so it never duplicates users.

Because the database lives on a PVC, data survives pod restarts and image
updates. This is an improvement over the tutorial baseline, where the SQLite
file lives inside the container filesystem.

Default credentials:

- `test@example.com` / `password`
- 10 additional demo players, all with password `password`.

Manual seed (safe to repeat):

```sh
kubectl -n dad-group-36 exec deploy/dad-api -- php artisan db:seed --force
```

### Backups

`k8s/50-sqlite-backup.yaml` runs `php artisan database:backup --keep=7` every
night at 03:00. It uses SQLite's `VACUUM INTO` to write a consistent copy to
`/data/backups/database-YYYYmmdd-HHMMSS.sqlite` on the same PVC and keeps the
seven newest files. Run it on demand with:

```sh
kubectl -n dad-group-36 create job --from=cronjob/dad-sqlite-backup dad-sqlite-backup-manual
kubectl -n dad-group-36 logs job/dad-sqlite-backup-manual
```

To restore, scale the API to zero, copy the chosen file over
`/data/database.sqlite` (for example with `kubectl cp`), then scale back to one.

## 7. Verify

```sh
kubectl -n dad-group-36 get pods,svc,ingress,pvc
kubectl -n dad-group-36 logs deploy/dad-api --tail=100
kubectl -n dad-group-36 logs deploy/dad-websockets --tail=100
```

From the browser (VPN or school network):

1. Open `http://web-dad-group-36-172.22.21.253.sslip.io/`.
2. Log in with `test@example.com` / `password` (R1).
3. Open `http://web-dad-group-36-172.22.21.253.sslip.io/about` and send an
   echo message (R2/R3).

Quick API checks over HTTP:

```sh
curl http://web-dad-group-36-172.22.21.253.sslip.io/api/metadata
curl -X POST http://web-dad-group-36-172.22.21.253.sslip.io/api/login \
  -H "Content-Type: application/json" \
  -H "Accept: application/json" \
  -d '{"email":"test@example.com","password":"password"}'
```

## 8. Redeploying a new version

```powershell
$REGISTRY = "registry-172.22.21.115.sslip.io/dad-group-36"
docker build -t "$REGISTRY/web:v1.0.1" --platform linux/amd64 ./frontend
docker push "$REGISTRY/web:v1.0.1"
```

Update `image:` in the corresponding manifest and run
`kubectl apply -f k8s/30-frontend.yaml`. Do not reuse tags: the node may keep a
cached image with the same tag.

## 9. Troubleshooting

| Symptom | What to check |
|---|---|
| `kubectl` cannot connect | VPN/school network; `~/.kube/config`. Verified on 16 Nov 2026: the `eduvpn.ipleiria.pt` profile routes `172.27.0.0/19` but not `172.22.21.0/24`, so the cluster and registry are unreachable over it. Use the campus network, or ask the teacher which VPN profile to use |
| `ImagePullBackOff` | Registry prefix and tag; `insecure-registries` in Docker Desktop; `kubectl -n dad-group-36 describe pod <pod>` |
| `CrashLoopBackOff` (API) | `kubectl -n dad-group-36 logs deploy/dad-api`; usually `APP_KEY` or SQLite permissions |
| Pod `Pending` | PVC not bound (`kubectl -n dad-group-36 get pvc`) |
| New API pod stuck in `ContainerCreating` after deleting the old one | Longhorn re-attaching the `ReadWriteOnce` volume: events show `Multi-Attach`/`volume ... is not ready for workloads`. It recovers on its own in a few minutes; do not panic-delete pods. Prefer `kubectl rollout restart deploy/dad-api` over deleting pods |
| API pod stuck in `ContainerCreating` with `MountVolume.MountDevice failed ... mount failed: exit status 32` or `mke2fs ... is apparently in use by the system` | The node it landed on cannot mount Longhorn volumes. Verified on 19 Nov 2026 on `dei-k3s-agent7-113`; recreating the PVC did not help, which proves it is node-level. Check the node with `kubectl -n dad-group-36 get pods -o wide`; `k8s/10-api.yaml` excludes that node with a `nodeAffinity` rule. Remove the rule once the node's Longhorn mounts are repaired |
| `/api/*` returns `200` with `Content-Type: text/html`, or `POST /api/login` returns `405` | The `dad-api` Service has no endpoints, so Traefik falls back to the `/` rule and Nginx serves the SPA. Confirm with `kubectl -n dad-group-36 get endpoints dad-api`; always check the `Content-Type`, not just the status code |
| 404 on `/api` | Ingress paths; `kubectl -n dad-group-36 describe ingress dad` |
| WebSocket does not connect | Open the browser console; check the `/socket.io` path and the ingress |
| SPA 404 on refresh | `frontend/nginx.conf` `try_files` fallback |
| Changes not visible | Bump the image tag and re-apply the deployment |
| `database is locked` | Keep `replicas: 1`; SQLite supports a single writer |

If path-based routing on the `web-` host misbehaves, the tutorial pattern is
three hosts (`web-`, `api-`, `ws-`). That requires a frontend rebuild with
absolute URLs (`VITE_API_BASE_URL`, `VITE_SOCKET_URL`) and CORS enabled on the
API, so it is only a fallback.

## 10. Notes and limitations

- SQLite requires `ReadWriteOnce` and a single API replica. This is a
  deliberate trade-off for the intermediate submission. Moving to MySQL would
  be the next step for the final delivery (the tutorials include an example).
- The API runs on PHP's built-in server (`php artisan serve`), single-threaded.
  It is enough for the evaluation workload; FrankenPHP or php-fpm + nginx would
  be the production choice.
- The WebSocket server keeps match state in memory, so a restart aborts live
  matches. That will be handled when the game logic is implemented.
- Containers run as non-root: the API as `www-data` (uid 33), the WebSocket
  server as `node` (uid 1000) and the SPA on the unprivileged nginx image
  (uid 101), all with privilege escalation disabled and Linux capabilities
  dropped. The API pod keeps `fsGroup: 33` so the SQLite volume stays writable.
- Sanctum tokens expire after 7 days (`SANCTUM_EXPIRATION`, in minutes) and
  login/register are rate limited per e-mail+IP and per IP.
