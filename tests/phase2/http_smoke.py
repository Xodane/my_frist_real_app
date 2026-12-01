#!/usr/bin/env python3
"""Dependency-free HTTP smoke checks for a locally running Al-Khalil app.
These checks issue GET requests only. They do not submit forms or modify data.
"""
from __future__ import annotations
import os
import sys
import urllib.error
import urllib.parse
import urllib.request

BASE_URL = os.environ.get("ALKHALIL_BASE_URL", "http://localhost/Alkhalil_system_management").rstrip("/")
TIMEOUT = 12
passed = 0
failed = 0


def check(ok: bool, name: str, detail: str = "") -> None:
    global passed, failed
    if ok:
        passed += 1
        print(f"PASS - {name}" + (f" ({detail})" if detail else ""))
    else:
        failed += 1
        print(f"FAIL - {name}" + (f" ({detail})" if detail else ""))


def fetch(path: str):
    url = BASE_URL + path
    req = urllib.request.Request(url, headers={"User-Agent": "AlKhalil-Phase2-SmokeTest/1.0"}, method="GET")
    opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor())
    try:
        with opener.open(req, timeout=TIMEOUT) as response:
            body = response.read(2_000_000).decode("utf-8", errors="replace")
            return response.status, response.geturl(), response.headers, body, None
    except urllib.error.HTTPError as exc:
        body = exc.read(2_000_000).decode("utf-8", errors="replace")
        return exc.code, exc.geturl(), exc.headers, body, None
    except Exception as exc:  # connection, DNS, timeout, etc.; don't print local secrets
        return None, url, {}, "", type(exc).__name__

print(f"Al-Khalil HTTP smoke checks\nBase URL: {BASE_URL}\nGET requests only; no forms are submitted.\n")

status, final_url, headers, body, error = fetch("/login.php")
check(status == 200 and error is None, "Login page returns HTTP 200", error or f"HTTP {status}")
if status == 200:
    check('name="username"' in body, "Login username field is present")
    check('name="password"' in body, "Login password field is present")
    check('name="csrf_token"' in body, "Login CSRF token field is present")
    cookie = headers.get("Set-Cookie", "")
    check("httponly" in cookie.lower(), "Session cookie has HttpOnly", "cookie header was checked without printing its value")
    check("samesite=lax" in cookie.lower(), "Session cookie has SameSite=Lax", "cookie header was checked without printing its value")

protected_paths = [
    ("admin/dashboard.php", "Unauthenticated admin dashboard redirects to login"),
    ("teacher/dashboard.php", "Unauthenticated teacher dashboard redirects to login"),
    ("parent/dashboard.php", "Unauthenticated parent dashboard redirects to login"),
]
for path, label in protected_paths:
    status, final_url, headers, body, error = fetch("/" + path)
    landed_on_login = error is None and urllib.parse.urlparse(final_url).path.rstrip("/").endswith("/login.php")
    check(landed_on_login, label, error or (f"landed at {urllib.parse.urlparse(final_url).path}; HTTP {status}"))

print(f"\nHTTP smoke results: {passed}/{passed + failed} passed; {failed} failed.")
print("Note: these are HTTP smoke checks, not full JavaScript/browser-interaction tests.")
sys.exit(0 if failed == 0 else 1)
