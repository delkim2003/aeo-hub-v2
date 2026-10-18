#!/usr/bin/env python3
"""AEO Hub V2 — Audit-Pipeline (Industrie-Standard, read-only).

Standardisierter Ablauf: SAST (Types) -> SAST (Security) -> SCA -> Secrets ->
DAST (opt-in) -> Projekt-Checks -> Accessibility/WCAG. Erzeugt
audit/reports/<timestamp>/{report.md, summary.json, raw/...}.

Nutzung:
  python3 scripts/audit_pipeline.py                 # alles ausser DAST
  python3 scripts/audit_pipeline.py --with-dast     # inkl. Nuclei gegen --target
  python3 scripts/audit_pipeline.py --stages s1,s3  # gezielt
  python3 scripts/audit_pipeline.py --jar-a A --jar-b B   # + Cache-Leak-Isolation
  python3 scripts/audit_pipeline.py --pages /de/user/login,/de/contact  # Pages-Auswahl

Exit: 0 = gruen (kein critical/high) | 1 = kritische/high Funde | 2 = Stufen-Fehler.
Nur Lesezugriffe: keine Schreibaktionen gegen DEV/PROD.
"""

import argparse
import json
import os
import re
import subprocess
import sys
import time
from datetime import datetime
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
REPORTS = ROOT / "audit" / "reports"

TOOLS = {
    "php": "php",
    "phpstan": "vendor/phpstan/phpstan/phpstan.phar",
    "psalm": "vendor/bin/psalm",
    "semgrep": "/home/philipp/bin/semgrep-venv/bin/semgrep",
    "composer": "composer",
    "trivy": "/home/philipp/bin/trivy",
    "gitleaks": "/home/philipp/bin/gitleaks",
    "nuclei": "/usr/local/bin/nuclei",
    "smoke": "scripts/smoke-routes.sh",
    "lighthouse": "/home/philipp/bin/lighthouse",
    "axe": "/home/philipp/bin/axe",
}


def run(cmd, timeout=300, cwd=ROOT):
    """Kommando ausfuehren, nie crashen: (rc, stdout+stderr)."""
    try:
        p = subprocess.run(
            cmd, cwd=str(cwd), capture_output=True, text=True, timeout=timeout
        )
        return p.returncode, (p.stdout or "") + (p.stderr or "")
    except subprocess.TimeoutExpired:
        return 124, f"[TIMEOUT nach {timeout}s]"
    except FileNotFoundError as e:
        return 127, f"[TOOL FEHLT] {e}"


def run3(cmd, timeout=300, cwd=ROOT, env=None):
    """Wie run(), aber (rc, stdout, stderr) getrennt — fuer JSON-parsebare Tools."""
    try:
        p = subprocess.run(
            cmd, cwd=str(cwd), capture_output=True, text=True, timeout=timeout, env=env
        )
        return p.returncode, p.stdout or "", p.stderr or ""
    except subprocess.TimeoutExpired:
        return 124, "", f"[TIMEOUT nach {timeout}s]"
    except FileNotFoundError as e:
        return 127, "", f"[TOOL FEHLT] {e}"


def parse_json(text):
    """Erstes JSON-Objekt/Array aus Text extrahieren; None wenn keines."""
    for opener, closer in (("{", "}"), ("[", "]")):
        i = text.find(opener)
        while i != -1:
            try:
                return json.loads(text[i:text.rfind(closer) + 1])
            except Exception:
                pass
            i = text.find(opener, i + 1)
    return None


def tool(name):
    t = TOOLS[name]
    return str(ROOT / t) if not t.startswith("/") else t


class Stage:
    def __init__(self, sid, title, timeout=300):
        self.sid, self.title, self.timeout = sid, title, timeout
        self.findings = []  # {severity, message, evidence}
        self.skipped = None
        self.error = None
        self.duration = 0.0

    def add(self, severity, message, evidence=""):
        self.findings.append({"severity": severity, "message": message, "evidence": evidence[:300]})


def parse_severity_count(text, keys=("ERROR", "WARNING", "INFO")):
    out = {}
    for k in keys:
        out[k] = len(re.findall(rf"\b{k}\b", text))
    return out


def stage_s1(raw):
    st = Stage("s1", "SAST/Types: PHPStan + php -l")
    t0 = time.time()
    rc, out, err = run3(["php", tool("phpstan"), "analyse", "--no-progress",
                         "--memory-limit=1G", "--error-format=json"], timeout=st.timeout)
    (raw / "phpstan.json").write_text(out + "\n--- STDERR ---\n" + err)
    data = parse_json(out)
    if data is None:
        st.add("high" if rc != 0 else "medium", f"PHPStan nicht parsebar (rc={rc})", (err or out)[:300])
    else:
        for f, errs in (data.get("files") or {}).items():
            for e in errs:
                st.add("high", f"PHPStan: {e.get('message', '')}", f)
        for e in (data.get("errors") or []):
            st.add("high", f"PHPStan-Internal: {e if isinstance(e, str) else e.get('message', '')}", "")
    # php -l ueber alle custom module
    rc2, out2 = run(["bash", "-c",
                     "find web/modules/custom -name '*.php' -print0 | xargs -0 -n1 php -l 2>&1 | grep -v 'No syntax errors' || true"])
    (raw / "phplint.txt").write_text(out2)
    if out2.strip():
        for line in out2.strip().splitlines()[:20]:
            st.add("high", "php -l Syntaxfehler", line)
    st.duration = time.time() - t0
    return st


def stage_s2(raw):
    st = Stage("s2", "SAST/Security: Psalm Taint + Semgrep", timeout=600)
    t0 = time.time()
    web = ROOT / "web"
    mods = ",".join(f"modules/custom/{m}" for m in
                    ["aeo_hub", "aeo_multihub", "aeo_challenges", "aeo_analytics", "aeo_sov", "aeo_feedback"])
    run(["php", str(ROOT / "vendor/mortenson/psalm-plugin-drupal/scripts/generate_entrypoint.php"), mods],
        timeout=60, cwd=web)
    rc, out, err = run3([str(ROOT / "vendor/bin/psalm"), "-c", "psalm.xml", "--taint-analysis",
                         "--no-cache", "--output-format=json"], timeout=st.timeout, cwd=web)
    (raw / "psalm.json").write_text(out + "\n--- STDERR ---\n" + err)
    merged = out + err
    if "crashed" in merged or "Could not get class storage" in merged:
        st.add("high", "Psalm CRASHED (Analyse unvollstaendig!)", merged[:300])
    elif "ServiceNotFound" in merged or "ServiceNotFoundException" in merged:
        st.add("high", "Psalm-Container unvollstaendig (fehlender Service)", merged[:300])
    else:
        data = parse_json(out)
        if data is None:
            st.add("medium", f"Psalm nicht parsebar (rc={rc})", merged[:200])
        else:
            for issue in data:
                sev = "high" if "Taint" in str(issue.get("type", "")) else "medium"
                st.add(sev, f"Psalm {issue.get('type', '')}: {issue.get('message', '')}",
                       f"{issue.get('file_name', '')}:{issue.get('line_from', '')}")
    if Path(tool("semgrep")).exists():
        rc2, out2, err2 = run3([tool("semgrep"), "--config", "p/php", "--json", "--quiet",
                                "web/modules/custom"], timeout=st.timeout)
        (raw / "semgrep.json").write_text(out2 + "\n--- STDERR ---\n" + err2)
        data = parse_json(out2)
        if data is None:
            st.add("medium", f"Semgrep rc={rc2} nicht parsebar", (err2 or out2)[:200])
        else:
            for r in data.get("results", []):
                sev = {"ERROR": "high", "WARNING": "medium"}.get(r.get("extra", {}).get("severity", ""), "low")
                st.add(sev, f"Semgrep: {r.get('check_id', '')}",
                       f"{r.get('path', '')}:{r.get('start', {}).get('line', '')}")
            for e in data.get("errors", []):
                st.add("low", "Semgrep-Fehler", str(e)[:200])
    else:
        st.skipped = "semgrep nicht installiert"
    st.duration = time.time() - t0
    return st


def stage_s3(raw):
    st = Stage("s3", "SCA: composer audit + Trivy", timeout=600)
    t0 = time.time()
    rc, out, err = run3(["composer", "audit", "--format=json"], timeout=120)
    (raw / "composer-audit.json").write_text(out + "\n--- STDERR ---\n" + err)
    data = parse_json(out)
    if data is not None:
        for pkg, advs in (data.get("advisories") or {}).items():
            for a in advs:
                st.add("high" if a.get("severity") in ("high", "critical", None) else "medium",
                       f"Composer CVE {pkg}: {a.get('advisoryId', '')}", str(a.get("title", ""))[:200])
    rc2, out2, err2 = run3([tool("trivy"), "fs", "--scanners", "vuln", "--severity", "HIGH,CRITICAL",
                            "--format", "json", "--quiet", "composer.lock"], timeout=st.timeout)
    (raw / "trivy.json").write_text(out2 + "\n--- STDERR ---\n" + err2)
    data2 = parse_json(out2)
    if data2 is not None:
        for res in data2.get("Results", []):
            for v in res.get("Vulnerabilities", []) or []:
                st.add("high", f"Trivy {v.get('VulnerabilityID', '')} in {v.get('PkgName', '')}",
                       str(v.get("Title", ""))[:200])
    elif rc2 not in (0, 1):
        st.add("medium", f"Trivy rc={rc2}", (err2 or out2)[:200])
    st.duration = time.time() - t0
    return st


def stage_s4(raw):
    st = Stage("s4", "Secrets: Gitleaks (Code + History)", timeout=300)
    t0 = time.time()
    rep = raw / "gitleaks.json"
    rc, out = run([tool("gitleaks"), "detect", "--source", ".", "--config", ".gitleaks.toml",
                   "--report-format", "json",
                   "--report-path", str(rep), "--no-banner", "--exit-code", "0"],
                  timeout=st.timeout)
    (raw / "gitleaks.log").write_text(out)
    if rep.exists():
        try:
            data = json.loads(rep.read_text() or "[]")
            for f in data:
                st.add("high", f"Secret gefunden: {f.get('RuleID', '')}",
                       f"{f.get('File', '')}:{f.get('StartLine', '')}")
        except Exception:
            st.add("medium", "gitleaks-Report nicht parsebar", out[:200])
    elif rc == 127:
        st.skipped = "gitleaks fehlt"
    st.duration = time.time() - t0
    return st


def stage_s5(raw, target):
    st = Stage("s5", f"DAST: Nuclei gegen {target}", timeout=420)
    t0 = time.time()
    rc, out = run([tool("nuclei"), "-u", target, "-severity", "critical,high,medium",
                   "-jsonl", "-silent", "-timeout", "5", "-retries", "1"], timeout=st.timeout)
    (raw / "nuclei.jsonl").write_text(out)
    for line in out.splitlines():
        line = line.strip()
        if not line.startswith("{"):
            continue
        try:
            d = json.loads(line)
            sev = {"critical": "critical", "high": "high"}.get(d.get("info", {}).get("severity", ""), "medium")
            st.add(sev, f"Nuclei: {d.get('info', {}).get('name', '')}", d.get("matched-at", ""))
        except Exception:
            pass
    st.duration = time.time() - t0
    return st


def stage_s6(raw, target, jar_a, jar_b):
    st = Stage("s6", "Projekt-Checks: Smoke + Beta-Gate + Header + Isolation", timeout=240)
    t0 = time.time()
    # Kalten-Zustands-Gate: Cache leeren VOR Smoke — deckt cache-maskierte Fehler ab
    # (18.10.: transienter Field-Map-Defekt war hinter warmem Render-Cache versteckt).
    rc_cr, out_cr = run([str(ROOT / "vendor/bin/drush"), "cr"], timeout=120)
    if rc_cr != 0:
        st.add("medium", f"drush cr fehlgeschlagen (rc={rc_cr})", out_cr[:200])
    rc, out = run(["bash", str(ROOT / "scripts" / "smoke-routes.sh"), target], timeout=120)
    (raw / "smoke.log").write_text(out)
    if rc != 0:
        st.add("high", "Smoke-Routen: mind. eine Route fehlerhaft", out[:300])
    rc, out = run(["curl", "-s", "-o", "/dev/null", "-w", "%{http_code}",
                   target + "/de/teamer/einreichungen"], timeout=30)
    if out.strip() != "403":
        st.add("high", f"Beta-Gate: anonym erwartet 403, gemessen {out.strip()}", "")
    rc, out = run(["curl", "-sI", target + "/de"], timeout=30)
    (raw / "headers.txt").write_text(out)
    for h in ("strict-transport-security", "x-content-type-options", "x-frame-options"):
        if h not in out.lower():
            st.add("medium", f"Security-Header fehlt: {h}", "")
    if jar_a and jar_b and Path(jar_a).exists() and Path(jar_b).exists():
        warm = run(["curl", "-s", "-b", jar_a, target + "/de/teamer/credits"], timeout=30)[1]
        probe = run(["curl", "-s", "-b", jar_b, target + "/de/teamer/credits"], timeout=30)[1]
        m1 = re.search(r"Guthaben:\s*(\d+)", warm)
        m2 = re.search(r"Guthaben:\s*(\d+)", probe)
        if m1 and m2 and m1.group(1) == m2.group(1):
            st.add("critical", "Cache-Leak: User B sieht Guthaben von User A", f"{m1.group(1)} == {m2.group(1)}")
        elif not (m1 and m2):
            st.add("medium", "Isolationsprobe nicht messbar (Marker fehlt)", "")
    else:
        st.skipped = (st.skipped or "") + " Isolationsprobe uebersprungen (keine --jar-a/--jar-b)"
    st.duration = time.time() - t0
    return st


def stage_s7(raw, target, pages):
    """Accessibility/WCAG: Lighthouse + Axe pro Seite.

    pages: Liste von Pfaden relativ zu --target (z.B. ['/de/user/login']).
    """
    st = Stage("s7", "Accessibility/WCAG: Lighthouse + Axe", timeout=600)
    t0 = time.time()

    lh_bin = tool("lighthouse")
    axe_bin = tool("axe")

    lh_ok = Path(lh_bin).exists()
    axe_ok = Path(axe_bin).exists()

    if not lh_ok and not axe_ok:
        st.skipped = "weder lighthouse noch axe installiert"
        st.duration = time.time() - t0
        return st

    env = dict(os.environ)
    env["PATH"] = env.get("PATH", "") + ":/home/philipp/bin"
    env["CHROME_PATH"] = "/home/philipp/.cache/ms-playwright/chromium-1237/chrome-linux64/chrome"

    for page in pages:
        page = page.strip()
        if not page:
            continue
        slug = page.lstrip("/").replace("/", "_")
        full_url = target.rstrip("/") + ("/" + page.lstrip("/") if page.startswith("/") else "/" + page)

        # --- Lighthouse ---
        if lh_ok:
            lh_json_path = str(raw / f"lh_{slug}.json")
            lh_cmd = [
                lh_bin, full_url,
                "--only-categories=accessibility,performance,seo,best-practices",
                "--output=json", f"--output-path={lh_json_path}",
                "--chrome-flags=--headless=new --no-sandbox --disable-dev-shm-usage",
                "--quiet",
            ]
            rc_lh, _stdout_lh, stderr_lh = run3(lh_cmd, timeout=180, env=env)
            if rc_lh != 0:
                st.add("medium", f"Lighthouse fehlgeschlagen (rc={rc_lh}) fuer {page}", stderr_lh[:200])
            elif Path(lh_json_path).exists():
                try:
                    data = json.loads(Path(lh_json_path).read_text())
                    # Zugriff auf category scores (0–1 float)
                    cats = data.get("categories", {})
                    audits = data.get("audits", {})

                    # Accessibility
                    a11y_score = (cats.get("accessibility", {}).get("score") or 0) * 100
                    if a11y_score < 100:
                        # failing audits in accessibility
                        a11y_refs = cats.get("accessibility", {}).get("auditRefs", [])
                        for ref in a11y_refs:
                            aud_id = ref.get("id", "")
                            aud = audits.get(aud_id, {})
                            # score kann None/0 sein = fail
                            if aud.get("score") in (None, 0) and aud.get("scoreDisplayMode") != "notApplicable":
                                title = aud.get("title", aud_id)
                                st.add("medium", f"LH-A11y: {title}", aud_id)

                    # Performance
                    perf_score = (cats.get("performance", {}).get("score") or 0) * 100
                    if perf_score < 90:
                        st.add("medium", f"LH Performance < 90 (Score {perf_score:.0f})", page)

                    # SEO
                    seo_score = (cats.get("seo", {}).get("score") or 0) * 100
                    if seo_score < 90:
                        st.add("low", f"LH SEO < 90 (Score {seo_score:.0f})", page)

                    # Best Practices
                    bp_score = (cats.get("best-practices", {}).get("score") or 0) * 100
                    if bp_score < 90:
                        st.add("low", f"LH Best-Practices < 90 (Score {bp_score:.0f})", page)

                except Exception as e:
                    st.add("medium", f"Lighthouse-JSON nicht parsebar: {e}", page)

        # --- Axe ---
        if axe_ok:
            axe_cmd = [
                axe_bin, full_url,
                "--chrome-options=no-sandbox,headless=new,disable-dev-shm-usage",
                "--tags", "wcag2a,wcag2aa,wcag22aa",
                "--stdout",
            ]
            rc_axe, stdout_axe, stderr_axe = run3(axe_cmd, timeout=120, env=env)
            (raw / f"axe_{slug}.json").write_text(stdout_axe)

            if rc_axe != 0:
                st.add("medium", f"Axe fehlgeschlagen (rc={rc_axe}) fuer {page}", stderr_axe[:200])
            else:
                axe_data = parse_json(stdout_axe)
                if axe_data is None:
                    st.add("medium", f"Axe stdout nicht parsebar fuer {page}", stdout_axe[:200])
                else:
                    # axe_data ist eine Liste; jedes Element hat .violations
                    items = axe_data if isinstance(axe_data, list) else [axe_data]
                    for item in items:
                        for v in item.get("violations", []):
                            impact = v.get("impact", "")
                            sev = {"critical": "high", "serious": "high",
                                    "moderate": "medium", "minor": "low"}.get(impact, "low")
                            vid = v.get("id", "?")
                            vhelp = v.get("help", "")
                            # Erstes CSS-Target als Evidence
                            nodes = v.get("nodes", [])
                            evidence = ""
                            if nodes and nodes[0].get("target"):
                                tgt = nodes[0]["target"]
                                if isinstance(tgt, list):
                                    evidence = ", ".join(str(x) for x in tgt[:3])
                                else:
                                    evidence = str(tgt)
                            st.add(sev, f"Axe {vid}: {vhelp}", evidence)

    st.duration = time.time() - t0
    return st


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("--target", default="http://100.93.250.103:8088")
    ap.add_argument("--with-dast", action="store_true")
    ap.add_argument("--stages", default="")
    ap.add_argument("--jar-a", default="")
    ap.add_argument("--jar-b", default="")
    ap.add_argument("--pages", default="/de/user/login,/de/contact,/de/autoren")
    args = ap.parse_args()

    ts = datetime.now().strftime("%Y%m%d_%H%M%S")
    raw = REPORTS / ts / "raw"
    raw.mkdir(parents=True, exist_ok=True)

    order = ["s1", "s2", "s3", "s4"]
    if args.with_dast:
        order.append("s5")
    order.append("s6")
    order.append("s7")
    if args.stages:
        order = [s.strip() for s in args.stages.split(",") if s.strip()]

    stages = {
        "s1": lambda: stage_s1(raw),
        "s2": lambda: stage_s2(raw),
        "s3": lambda: stage_s3(raw),
        "s4": lambda: stage_s4(raw),
        "s5": lambda: stage_s5(raw, args.target),
        "s6": lambda: stage_s6(raw, args.target, args.jar_a, args.jar_b),
        "s7": lambda: stage_s7(raw, args.target, [p.strip() for p in args.pages.split(",") if p.strip()]),
    }

    results = []
    for sid in order:
        print(f"[{sid}] laeuft ...", flush=True)
        st = stages[sid]()
        results.append(st)
        crit = sum(1 for f in st.findings if f["severity"] in ("critical", "high"))
        print(f"[{sid}] fertig ({st.duration:.0f}s): {len(st.findings)} Funde, {crit} critical/high"
              + (f" | uebersprungen: {st.skipped}" if st.skipped else ""), flush=True)

    sev_rank = {"critical": 4, "high": 3, "medium": 2, "low": 1, "info": 0}
    worst = max([sev_rank.get(f["severity"], 0) for st in results for f in st.findings] or [0])

    summary = {
        "timestamp": ts,
        "target": args.target,
        "exit": 2 if any(st.error for st in results) else (1 if worst >= 3 else 0),
        "stages": [
            {
                "id": st.sid,
                "title": st.title,
                "duration_s": round(st.duration, 1),
                "skipped": st.skipped,
                "findings": st.findings,
            }
            for st in results
        ],
    }
    (REPORTS / ts / "summary.json").write_text(json.dumps(summary, indent=2, ensure_ascii=False))

    lines = [f"# Audit-Pipeline Report — {ts}", "",
             f"- Ziel: {args.target}",
             f"- Git: {run(['git', 'rev-parse', '--short', 'HEAD'])[1].strip()}",
             f"- Gesamt: {sum(len(st.findings) for st in results)} Funde | "
             f"critical/high: {sum(1 for st in results for f in st.findings if f['severity'] in ('critical', 'high'))}", ""]
    lines.append("| Stufe | Status | Funde | critical/high | Dauer |")
    lines.append("|-------|--------|-------|---------------|-------|")
    for st in results:
        crit = sum(1 for f in st.findings if f["severity"] in ("critical", "high"))
        status = "SKIP" if st.skipped else ("OK" if not st.findings else "FUNDE")
        lines.append(f"| {st.sid} {st.title} | {status} | {len(st.findings)} | {crit} | {st.duration:.0f}s |")
    lines.append("")
    for st in results:
        if st.findings:
            lines.append(f"## {st.sid} — {st.title}")
            for f in sorted(st.findings, key=lambda x: -sev_rank.get(x["severity"], 0)):
                lines.append(f"- **[{f['severity']}]** {f['message']}" + (f" — `{f['evidence']}`" if f["evidence"] else ""))
            lines.append("")
        if st.skipped:
            lines.append(f"_{st.sid} uebersprungen: {st.skipped}_")
    (REPORTS / ts / "report.md").write_text("\n".join(lines))

    print("\n".join(lines[:22]))
    print(f"\nReport: {REPORTS / ts / 'report.md'}")
    sys.exit(summary["exit"])


if __name__ == "__main__":
    main()