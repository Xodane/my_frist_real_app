#!/usr/bin/env python3
"""Chromium browser smoke tests using Playwright for Python (no Node.js required).
Uses only the login page and GETs to protected pages; no login is attempted and no app data is changed.
"""
from __future__ import annotations
import os
import sys
from pathlib import Path

BASE_URL = os.environ.get("ALKHALIL_BASE_URL", "http://localhost/Alkhalil_system_management").rstrip("/")
RESULTS_DIR = Path(__file__).resolve().parent / "results"
RESULTS_DIR.mkdir(parents=True, exist_ok=True)

try:
    from playwright.sync_api import sync_playwright
except ImportError:
    print("BLOCKED - Playwright for Python is not installed.")
    print("Install with: python -m pip install --user playwright")
    print("Then install Chromium with: python -m playwright install chromium")
    sys.exit(2)

passed = 0
failed = 0


def check(ok: bool, label: str, detail: str = "") -> None:
    global passed, failed
    if ok:
        passed += 1
        print(f"PASS - {label}" + (f" ({detail})" if detail else ""))
    else:
        failed += 1
        print(f"FAIL - {label}" + (f" ({detail})" if detail else ""))

with sync_playwright() as p:
    try:
        browser = p.chromium.launch(headless=True)
    except Exception as exc:
        print("BLOCKED - Chromium browser is not installed or cannot launch.")
        print("Run: python -m playwright install chromium")
        print(f"Details: {type(exc).__name__}")
        sys.exit(2)

    context = browser.new_context(viewport={"width": 1365, "height": 900})
    page = context.new_page()
    page_errors: list[str] = []
    page.on("pageerror", lambda exc: page_errors.append(str(exc)))

    try:
        response = page.goto(BASE_URL + "/login.php", wait_until="domcontentloaded", timeout=20000)
        check(response is not None and response.status == 200, "Chromium opens login page", f"HTTP {response.status if response else 'no response'}")
        check(page.locator('input[name="username"]').count() == 1, "Username field renders")
        check(page.locator('input[name="password"]').count() == 1, "Password field renders")
        check(page.locator('input[name="csrf_token"]').count() == 1, "CSRF field renders")
        check(page.locator('button[name="login"]').count() == 1, "Login submit button renders")
        page.screenshot(path=str(RESULTS_DIR / "login-desktop.png"), full_page=True)

        cookies = context.cookies()
        session_cookies = [c for c in cookies if c.get("name") == "PHPSESSID"]
        check(bool(session_cookies), "PHP session cookie is issued")
        if session_cookies:
            session_cookie = session_cookies[0]
            check(bool(session_cookie.get("httpOnly")), "Session cookie is HttpOnly")
            check(str(session_cookie.get("sameSite", "")).lower() == "lax", "Session cookie SameSite=Lax", str(session_cookie.get("sameSite", "not set")))

        page.set_viewport_size({"width": 390, "height": 844})
        page.reload(wait_until="domcontentloaded")
        page.screenshot(path=str(RESULTS_DIR / "login-mobile.png"), full_page=True)
        overflow = page.evaluate("document.documentElement.scrollWidth > window.innerWidth + 2")
        check(not overflow, "Login page has no horizontal overflow at 390px viewport")

        for rel_path, label in [
            ("admin/dashboard.php", "Unauthenticated admin page redirects to login"),
            ("teacher/dashboard.php", "Unauthenticated teacher page redirects to login"),
            ("parent/dashboard.php", "Unauthenticated parent page redirects to login"),
        ]:
            response = page.goto(BASE_URL + "/" + rel_path, wait_until="domcontentloaded", timeout=20000)
            from urllib.parse import urlparse
            landed = urlparse(page.url).path.rstrip("/").endswith("/login.php")
            check(landed, label, f"HTTP {response.status if response else 'no response'}; landed at {urlparse(page.url).path}")

        check(not page_errors, "No uncaught JavaScript page errors", "; ".join(page_errors[:2]))
    except Exception as exc:
        check(False, "Browser test completed without exception", type(exc).__name__ + ": " + str(exc)[:180])
    finally:
        context.close()
        browser.close()

print(f"\nBrowser smoke results: {passed}/{passed + failed} passed; {failed} failed.")
print(f"Screenshots (if reached): {RESULTS_DIR}")
print("Safety: no credentials entered; no application data was modified.")
sys.exit(0 if failed == 0 else 1)
