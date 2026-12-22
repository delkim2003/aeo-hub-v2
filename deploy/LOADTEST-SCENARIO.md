# Load-Test-Szenario AEO Hub V2 (QA-Plan Phase 2f)

Stand: 22.12.2026 · Definition KEIN Code — Durchführung nur auf DEV/Staging, nie auf PROD.

## Ziel

Die PROD-Lastspitzen (Load > 10 auf dem Shared Hosting, 22.12. gemessen) sollen
vor dem Deploy eingeordnet werden: schafft das 11.5-Release die typische Last
besser/schlechter als 11.4.15? Messgröße: Antwortzeit + Fehlerquote.

## Werkzeug

k6 (günstig, Skript-basiert, kein DSGVO-Cloud-Dienst — lokal lauffähig).
Alternative: wrk (einfacher), Locust (Python). Empfehlung: k6.

## Szenarien (gegen DEV, 100.93.250.103:8088)

| Szenario | Pfade | VUs | Dauer | Zielwert |
|---|---|---|---|---|
| S1 Basis | /de | 10 | 2 min | p95 < 800 ms, 0 % Fehler |
| S2 Katalog | /produkte + /produkte/alle | 20 | 3 min | p95 < 1.200 ms, < 1 % Fehler |
| S3 Blog-Last | 3 Blog-Artikel (statisch) | 15 | 2 min | p95 < 900 ms, 0 % Fehler |
| S4 Spike | /de | 0→50 VUs in 30 s | 1 min | keine 5xx, Erholung < 30 s |
| S5 API/Score | /de + /produkte (Cache kalt) | 10 | 2 min | p95 < 1.500 ms |

## Ablauf

1. Vor dem PROD-Deploy: Szenarien auf DEV (11.5.1) laufen lassen, Werte notieren.
2. Zum Vergleich: dieselben Szenarien auf PROD (11.4.15) — nur als Stichprobe
   mit niedriger Last (5 VUs, 60 s), damit der Live-Betrieb nicht leidet.
3. Nach dem PROD-Deploy: S5 wiederholen (kalt) → Vergleich mit der DEV-Baseline.
4. Abweichung > 30 % Antwortzeit oder jede 5xx-Rate > 1 % = Alarm + Bewertung
   vor der GO-Entscheidung für Folge-Deploys.

## k6-Basis-Skript (S1, anpassbar)

```js
import http from 'k6/http';
import { check, sleep } from 'k6';
export const options = {
  stages: [{ target: 10, duration: '30s' }, { target: 10, duration: '90s' }],
  thresholds: { http_req_duration: ['p(95)<800'], http_req_failed: ['rate<0.01'] },
};
export default function () {
  const res = http.get(__ENV.BASE_URL + '/de');
  check(res, { 'status 200': (r) => r.status === 200 });
  sleep(1);
}
```

Aufruf: `k6 run -e BASE_URL=http://100.93.250.103:8088 loadtest-s1.js`

## Grenzen

- Shared Hosting (World4you): Lasttests nur in Zeiten geringer Nutzung.
- Beta-Gate 403 auf PROD für anonyme Requests → Lasttest nur gegen DEV
  (offen) oder mit Test-Session.
- Nie gegen PROD mit hoher Last (Riskante Aktion, nur Freigabe Philipp).
