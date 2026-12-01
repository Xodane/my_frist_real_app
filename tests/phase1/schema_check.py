"""Schema-vs-query check: every table/column used in PHP SQL strings must exist in sql/alkhalil_system.sql."""
import json, re, sys, os, subprocess, collections
here = os.path.dirname(os.path.abspath(__file__))
root = os.path.abspath(os.path.join(here, '..', '..')) + '/'
sql = open(root + 'sql/alkhalil_system.sql', encoding='utf-8').read()

# --- schema from dump ---
schema = {}
for m in re.finditer(r'CREATE TABLE `(\w+)` \((.*?)\n\)[^;]*;', sql, re.S):
    body = m.group(2)
    cols = set(re.findall(r'^\s*,?`(\w+)`\s', body, re.M))
    schema[m.group(1)] = cols
# view columns (exam_final_results view overrides)
vm = re.search(r'VIEW `exam_final_results` AS\s+SELECT(.*?)FROM', sql, re.S)
if vm:
    schema['exam_final_results'] = set(re.findall(r'AS (\w+)', vm.group(1)))
# ALTER TABLE ... ADD COLUMN in dump (none found earlier) ignored

# Optional tables: code wraps these in try/catch and works without them.
OPTIONAL_TABLES = {'quran_progress', 'login_logs', 'CURRENT_TIMESTAMP'}
KW = set('''WHERE ON LEFT RIGHT INNER OUTER CROSS JOIN SET GROUP ORDER LIMIT USING VALUES SELECT AS UNION HAVING FROM AND OR NOT NULL SEL SELECT DUPLICATE KEY UPDATE INTO'''.split())
data = json.loads(subprocess.check_output(['php', os.path.join(here, 'extract_sql.php'), root]).decode('utf-8'))
if len(data) < 50:
    print('FAIL - extractor found only', len(data), 'SQL strings; scan is not reliable'); sys.exit(1)
issues = collections.defaultdict(list)
for d in data:
    s = re.sub(r'\s+', ' ', d['sql'])
    f = d['file'].replace(root, ''); loc = f"{f}:{d['line']}"
    if re.search(r'information_schema|^\s*SHOW |^\s*SET ', s, re.I): continue
    aliases = {}
    tables_used = []
    s_nodup = re.sub(r'DUPLICATE KEY UPDATE.*$', '', s, flags=re.I)
    selaliases = set(re.findall(r'\bAS\s+`?(\w+)`?', s, re.I)) | set(re.findall(r'\)\s+(\w+)\s*(?:,|FROM)', s, re.I))
    for m in re.finditer(r'\b(FROM|JOIN|UPDATE|INTO)\s+`?(\w+)`?(?:\s+(?:AS\s+)?`?(\w+)`?)?', s_nodup, re.I):
        t = m.group(2)
        if t.upper() in KW or t.startswith(':'): continue
        if t not in schema:
            if t.lower() in ('dual',) or t in OPTIONAL_TABLES: continue
            issues['MISSING TABLE'].append((loc, t, s[:110])); continue
        tables_used.append(t)
        aliases[t] = t
        a = m.group(3)
        if a and a.upper() not in KW:
            aliases[a] = t
    # qualified refs alias.col
    for m in re.finditer(r'\b(\w+)\.(\w+)\b', s):
        a, c = m.group(1), m.group(2)
        if a in aliases and aliases[a] in schema:
            if c not in schema[aliases[a]] and not c.isdigit():
                issues['MISSING COLUMN'].append((loc, f"{aliases[a]}.{c}", s[:110]))
    # INSERT INTO t (cols)
    m = re.match(r'\s*(?:INSERT|REPLACE)\s+(?:IGNORE\s+)?INTO\s+`?(\w+)`?\s*\(([^)]*)\)', s, re.I)
    if m and m.group(1) in schema:
        for c in re.findall(r'`?(\w+)`?', m.group(2)):
            if c not in schema[m.group(1)]:
                issues['MISSING COLUMN'].append((loc, f"{m.group(1)}.{c} (INSERT)", s[:110]))
    # UPDATE t SET a=?, b=?
    m = re.match(r'\s*UPDATE\s+`?(\w+)`?(?:\s+\w+)?\s+SET (.*?)(?: WHERE |$)', s, re.I)
    if m and m.group(1) in schema:
        for c in re.findall(r'(?:^|,\s*)`?(?:\w+\.)?(\w+)`?\s*=', m.group(2)):
            if c not in schema[m.group(1)]:
                issues['MISSING COLUMN'].append((loc, f"{m.group(1)}.{c} (UPDATE SET)", s[:110]))
    # unqualified WHERE/AND col on single-table statements
    if len(set(tables_used)) == 1 and not re.search(r'\bJOIN\b|\bSELECT\b.*\bSELECT\b', s, re.I):
        t = tables_used[0]
        for m in re.finditer(r'\b(?:WHERE|AND|OR|ORDER BY|GROUP BY)\s+`?(\w+)`?\s*(?:=|<|>|!=|LIKE|IN|IS|BETWEEN|,|$| DESC| ASC)', s, re.I):
            c = m.group(1)
            if c in selaliases or c.upper() in KW or c.isdigit() or c.startswith(':') or c not in c.lower() and False: continue
            if c.lower() in ('date','count','sum','curdate','now','rand','year','month','coalesce','lower','upper','concat','not','exists'): continue
            if c not in schema[t]:
                issues['MISSING COLUMN (unqualified)'].append((loc, f"{t}.{c}", s[:110]))

total = 0
for k, v in issues.items():
    seen = set(); print(f"\n##### {k} ({len(v)})")
    for loc, what, snip in sorted(v):
        key = (loc, what)
        if key in seen: continue
        seen.add(key); total += 1
        print(f"  {loc:48s} {what:42s} | {snip}")
print('\nTOTAL issues:', total)
