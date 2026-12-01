<?php
// Usage: php extract_sql.php <root>  -> JSON lines of SQL-looking string literals
$root = $argv[1];
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
$out = [];
foreach ($it as $f) {
    $p = $f->getPathname();
    if (substr($p, -4) !== '.php' || strpos($p, '/.git/') !== false || strpos($p, '/tests/') !== false) continue;
    $toks = token_get_all(file_get_contents($p));
    $n = count($toks);
    $buf = null; $line = 0; $mode = null;
    for ($i = 0; $i < $n; $i++) {
        $t = $toks[$i];
        if (is_array($t)) {
            if ($t[0] === T_CONSTANT_ENCAPSED_STRING && $buf === null) {
                $s = substr($t[1], 1, -1);
                $out[] = [$p, $t[2], $s];
            } elseif ($t[0] === T_START_HEREDOC) {
                $buf = ''; $line = $t[2]; $mode = 'heredoc';
            } elseif ($t[0] === T_END_HEREDOC && $mode === 'heredoc') {
                $out[] = [$p, $line, $buf]; $buf = null; $mode = null;
            } elseif ($buf !== null) {
                if ($t[0] === T_ENCAPSED_AND_WHITESPACE) $buf .= $t[1];
                else $buf .= ' :v ';
            }
        } else {
            if ($t === '"') {
                if ($buf === null) { $buf = ''; $line = $toks[$i-1][2] ?? 0; $mode = 'dq'; }
                elseif ($mode === 'dq') { $out[] = [$p, $line, $buf]; $buf = null; $mode = null; }
            }
        }
    }
}
$res = [];
foreach ($out as [$p, $l, $s]) {
    if (preg_match('/\b(SELECT|INSERT\s+INTO|UPDATE|DELETE\s+FROM|REPLACE\s+INTO)\b/i', $s) && preg_match('/\b(FROM|INTO|UPDATE|SET|JOIN)\b/i', $s)) {
        $res[] = ['file' => $p, 'line' => $l, 'sql' => $s];
    }
}
echo json_encode($res, JSON_UNESCAPED_UNICODE);
