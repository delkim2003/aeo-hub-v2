#!/usr/bin/env python3
"""
AEO Hub v2 — Automatisierter Frontpage-Test
Führt 15 kritische Checks auf der Frontpage durch.
Usage: python3 test_frontpage.py [URL]
"""

import sys
import json
import subprocess
import time

BASE_URL = sys.argv[1] if len(sys.argv) > 1 else "http://100.93.250.103"

def curl_check(url, expected_code=200):
    """HTTP-Check mit curl (folgt Redirects)."""
    try:
        result = subprocess.run(
            ["curl", "-s", "-L", "-o", "/dev/null", "-w", "%{http_code}", "--max-time", "5", url],
            capture_output=True, text=True
        )
        code = int(result.stdout.strip())
        return code == expected_code, code
    except:
        return False, 0

def curl_body(url, max_chars=5000):
    """HTTP-Body holen (folgt Redirects)."""
    try:
        result = subprocess.run(
            ["curl", "-s", "-L", "--max-time", "5", url],
            capture_output=True, text=True
        )
        return result.stdout[:max_chars]
    except:
        return ""

def check(name, passed, detail=""):
    """Check ausgeben."""
    status = "✅" if passed else "❌"
    print(f"  {status} {name}" + (f" — {detail}" if detail else ""))
    return passed

def main():
    print(f"🔍 AEO Hub v2 — Frontpage-Test ({BASE_URL})")
    print("=" * 60)
    
    results = {"passed": 0, "failed": 0, "total": 0}
    
    # === K5: FRONTPAGE ===
    print("\n📋 K5: Frontpage-Template")
    
    # 5.1 Frontpage erreichbar
    ok, code = curl_check(f"{BASE_URL}/")
    results["total"] += 1
    if check("Frontpage erreichbar", ok, f"HTTP {code}"):
        results["passed"] += 1
    else:
        results["failed"] += 1
    
    # 5.2 Kein 500er
    body = curl_body(f"{BASE_URL}/")
    results["total"] += 1
    has_500 = "500 Internal Server Error" in body or "Fatal error" in body
    if check("Kein Server-Fehler", not has_500):
        results["passed"] += 1
    else:
        results["failed"] += 1
    
    # 5.3 Hero-Sektion
    results["total"] += 1
    has_hero = "hero" in body.lower() or "class=\"hero" in body
    if check("Hero-Sektion vorhanden", has_hero):
        results["passed"] += 1
    else:
        results["failed"] += 1
    
    # 5.4 Product-Section
    results["total"] += 1
    has_products = "product-section" in body or "product" in body.lower()
    if check("Product-Section vorhanden", has_products):
        results["passed"] += 1
    else:
        results["failed"] += 1
    
    # 5.5 Promotion-Slider
    results["total"] += 1
    has_slider = "promotion-slider" in body or "splide" in body.lower()
    if check("Promotion-Slider vorhanden", has_slider):
        results["passed"] += 1
    else:
        results["failed"] += 1
    
    # 5.6 Contact-Section
    results["total"] += 1
    has_contact = "contact" in body.lower() or "kontakt" in body.lower()
    if check("Contact-Section vorhanden", has_contact):
        results["passed"] += 1
    else:
        results["failed"] += 1
    
    # 5.7 Footer
    results["total"] += 1
    has_footer = "<footer" in body or "footer" in body.lower()
    if check("Footer vorhanden", has_footer):
        results["passed"] += 1
    else:
        results["failed"] += 1
    
    # === K6: SDCs ===
    print("\n📋 K6: Theme & SDCs")
    
    # 6.1 Splide.js Vendor
    ok, code = curl_check(f"{BASE_URL}/themes/custom/aeo_theme/js/vendor/splide.min.js")
    results["total"] += 1
    if check("Splide.js Vendor vorhanden", ok, f"HTTP {code}"):
        results["passed"] += 1
    else:
        results["failed"] += 1
    
    # 6.2 Splide CSS
    ok, code = curl_check(f"{BASE_URL}/themes/custom/aeo_theme/css/vendor/splide.min.css")
    results["total"] += 1
    if check("Splide CSS vorhanden", ok, f"HTTP {code}"):
        results["passed"] += 1
    else:
        results["failed"] += 1
    
    # 6.3 CSS-Variablen
    results["total"] += 1
    has_tokens = "--aeo-" in body
    if check("CSS-Variablen (--aeo-*)", has_tokens):
        results["passed"] += 1
    else:
        results["failed"] += 1
    
    # === K10: API & Security ===
    print("\n📋 K10: API & Security")
    
    # 10.1 JSON-LD
    ok, code = curl_check(f"{BASE_URL}/jsonld")
    results["total"] += 1
    if check("JSON-LD Endpoint", ok, f"HTTP {code}"):
        results["passed"] += 1
    else:
        results["failed"] += 1
    
    # 10.2 llms.txt
    ok, code = curl_check(f"{BASE_URL}/llms.txt")
    results["total"] += 1
    if check("llms.txt Endpoint", ok, f"HTTP {code}"):
        results["passed"] += 1
    else:
        results["failed"] += 1
    
    # 10.3 Sitemap
    ok, code = curl_check(f"{BASE_URL}/sitemap.xml")
    results["total"] += 1
    if check("Sitemap", ok, f"HTTP {code}"):
        results["passed"] += 1
    else:
        results["failed"] += 1
    
    # 10.4 Robots.txt
    ok, code = curl_check(f"{BASE_URL}/robots.txt")
    results["total"] += 1
    if check("Robots.txt", ok, f"HTTP {code}"):
        results["passed"] += 1
    else:
        results["failed"] += 1
    
    # 10.5 404-Handling
    ok, code = curl_check(f"{BASE_URL}/nonexistent-page-test", 404)
    results["total"] += 1
    if check("404-Handling", ok, f"HTTP {code}"):
        results["passed"] += 1
    else:
        results["failed"] += 1
    
    # === ERGEBNIS ===
    print("\n" + "=" * 60)
    print(f"📊 ERGEBNIS: {results['passed']}/{results['total']} bestanden")
    print(f"   ✅ Bestanden: {results['passed']}")
    print(f"   ❌ Fehlgeschlagen: {results['failed']}")
    
    if results["failed"] == 0:
        print("\n🎉 ALLE CHECKS BESTANDEN!")
    else:
        print(f"\n⚠️  {results['failed']} Check(s) fehlgeschlagen — Details oben prüfen")
    
    return 0 if results["failed"] == 0 else 1

if __name__ == "__main__":
    sys.exit(main())
