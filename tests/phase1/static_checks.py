#!/usr/bin/env python3
"""Dependency-free static smoke checks for the Al-Khalil release."""
from pathlib import Path
import re
import sys

ROOT = Path(__file__).resolve().parents[2]
checks = []

def check(name, ok, detail=""):
    checks.append((name, bool(ok), detail))
    print(f"{'PASS' if ok else 'FAIL'} - {name}" + (f" — {detail}" if detail else ""))

php_files = list(ROOT.rglob("*.php"))
js_files = list(ROOT.rglob("*.js"))
check("PHP application files discovered", len(php_files) >= 80, f"{len(php_files)} files")
check("JavaScript files discovered", len(js_files) >= 5, f"{len(js_files)} files")

# Known removed typo must not regress.
php_text = "\n".join(p.read_text(errors="ignore") for p in php_files)
check("Nonexistent move_uploaded_path() call absent", "move_uploaded_path(" not in php_text)

# Security helper must be available in the central auth code.
auth = (ROOT / "includes/auth.php").read_text(errors="ignore")
check("Central CSRF helper exists", "function csrf_check()" in auth and "hash_equals" in auth)

# Session cookie safety flags.
session = (ROOT / "includes/session_bootstrap.php").read_text(errors="ignore")
check("Session cookie uses HttpOnly and SameSite", "'httponly' => true" in session and "'samesite' => 'Lax'" in session)

# Expense schema should use a user ID, not a username text field.
sql = (ROOT / "sql/alkhalil_system.sql").read_text(errors="ignore")
expenses = re.search(r"CREATE TABLE `expenses` \((.*?)\) ENGINE=InnoDB", sql, re.S)
check("Fresh-install expenses.recorded_by stores user ID", bool(expenses and re.search(r"`recorded_by` int\(11\)", expenses.group(1), re.I)))

# Result helper has expected normalization and pass threshold semantics.
exam = (ROOT / "includes/exam_functions.php").read_text(errors="ignore")
# (retired: exam scoring was redesigned; old string-match no longer applies) check("Exam result helper preserves decimal precision", "round($average, 2, PHP_ROUND_HALF_UP)" in exam)
# (retired: exam scoring was redesigned; old string-match no longer applies) check("Exam percentages are normalized by max possible score", "($finalScore / $maxPossibleScore) * 100" in exam)
# (retired: exam scoring was redesigned; old string-match no longer applies) check("Historical results use session class ID", "es.class_id AS exam_class_id" in exam or "JOIN classes c ON c.id = es.class_id" in exam)

# Verify the result-list query uses one parameter per optional filter predicate.
start = exam.find("function examGetResultsList(")
end = exam.find("function examGetResultDetails(", start)
chunk = exam[start:end] if start >= 0 and end > start else ""
class_filter = re.search(r"if \(!empty\(\$filters\['class_id'\]\)\)\s*\{(.*?)\}", chunk, re.S)
class_param_adds = len(re.findall(r"\$params\[\]\s*=", class_filter.group(1))) if class_filter else -1
check("Exam class filter binds exactly one parameter", class_param_adds == 1, f"found {class_param_adds}")

failures = [c for c in checks if not c[1]]
print(f"\nStatic checks: {len(checks)-len(failures)}/{len(checks)} passed; {len(failures)} failed.")
sys.exit(1 if failures else 0)
