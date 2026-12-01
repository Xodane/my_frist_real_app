"""Every PHP endpoint in admin/teacher/parent must load the global CSRF guard
(directly via includes/csrf_guard.php or through includes/auth.php)."""
import os, re, sys
root = os.path.abspath(os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', '..'))
bad = []
for d in ('admin', 'teacher', 'parent'):
    for f in sorted(os.listdir(os.path.join(root, d))):
        if not f.endswith('.php'): continue
        s = open(os.path.join(root, d, f), encoding='utf-8', errors='ignore').read()
        if not re.search(r'includes/(auth|csrf_guard)\.php', s):
            bad.append(f'{d}/{f}')
auth = open(os.path.join(root, 'includes', 'auth.php'), encoding='utf-8').read()
if 'csrf_guard.php' not in auth:
    bad.append('includes/auth.php (does not load csrf_guard.php)')
for b in bad: print('FAIL - no CSRF guard:', b)
if bad: sys.exit(1)
print('PASS - CSRF guard loaded by every admin/teacher/parent endpoint')
