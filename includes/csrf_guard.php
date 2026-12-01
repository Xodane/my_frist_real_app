<?php
/**
 * Global CSRF guard. Include right after session start / auth on every page or
 * endpoint that can change data. Safe to include more than once.
 */
require_once __DIR__ . '/csrf.php';
if (defined('CSRF_GUARD_LOADED')) { return; }
define('CSRF_GUARD_LOADED', true);

// =========================================
// GLOBAL CSRF PROTECTION (defence in depth)
// Every authenticated POST must carry the session CSRF token, either as the
// `csrf_token` field or in the `X-CSRF-Token` header. Forms and same-origin
// fetch()/XMLHttpRequest calls get the token injected automatically by the
// output filter below, so individual pages do not need to remember it.
// =========================================
// State-changing GET links (delete/close/open/activate/...) must carry the token too,
// so a link on another website cannot trigger them. Links are rewritten automatically below.
const CSRF_GET_VERBS = 'delete|close|open|activate|deactivate|toggle_status|suspend';
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET'
    && isset($_GET['action']) && is_string($_GET['action'])
    && preg_match('/^(' . CSRF_GET_VERBS . ')$/', $_GET['action'])) {
    $__t = $_GET['csrf_token'] ?? '';
    if (!is_string($__t) || $__t === '' || empty($_SESSION['csrf_token'])
        || !hash_equals((string) $_SESSION['csrf_token'], $__t)) {
        http_response_code(403);
        echo 'طلب غير صالح (CSRF). ارجع إلى الصفحة السابقة وأعد تحميلها ثم حاول مرة أخرى.';
        exit;
    }
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $__csrfSent = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!is_string($__csrfSent) || $__csrfSent === ''
        || empty($_SESSION['csrf_token'])
        || !hash_equals((string) $_SESSION['csrf_token'], $__csrfSent)) {
        http_response_code(403);
        $__wantsJson = stripos($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') !== false
            || ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest';
        if ($__wantsJson) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'message' => 'انتهت صلاحية الجلسة أو الطلب غير صالح. أعد تحميل الصفحة.']);
        } else {
            echo 'طلب غير صالح (CSRF). أعد تحميل الصفحة وحاول مرة أخرى.';
        }
        exit;
    }
    // Make csrf_check() inside pages pass even for header-only requests.
    $_POST['csrf_token'] = (string) $_SESSION['csrf_token'];
}

if (!function_exists('csrf_inject_output')) {
    function csrf_inject_output(string $html): string
    {
        // Only touch real HTML pages (never downloads, JSON, or exports).
        foreach (headers_list() as $__h) {
            if (stripos($__h, 'Content-Disposition:') === 0
                || (stripos($__h, 'Content-Type:') === 0 && stripos($__h, 'text/html') === false)) {
                return $html;
            }
        }
        if (stripos($html, '<form') === false && stripos($html, '</head>') === false) {
            return $html;
        }
        $token = htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8');

        // 1) Add a hidden token to every POST form that does not already have one.
        $html = preg_replace_callback(
            '#<form\b[^>]*>.*?</form>#is',
            function ($m) use ($token) {
                $block = $m[0];
                if (!preg_match('/\bmethod\s*=\s*["\']?post/i', $block)
                    || stripos($block, 'name="csrf_token"') !== false
                    || stripos($block, "name='csrf_token'") !== false) {
                    return $block;
                }
                return preg_replace('#(<form\b[^>]*>)#i',
                    '$1<input type="hidden" name="csrf_token" value="' . $token . '">', $block, 1);
            },
            $html
        ) ?? $html;

        // 1b) Add the token to state-changing GET links (…?action=delete&id=1).
        $html = preg_replace(
            '/(\baction=(?:' . CSRF_GET_VERBS . '))(?![A-Za-z0-9_])/',
            '$1&csrf_token=' . $token,
            $html
        ) ?? $html;

        // 2) Make same-origin fetch()/XHR POSTs send the token header.
        if (stripos($html, '</head>') !== false && stripos($html, 'data-csrf-shim') === false) {
            $shim = '<script data-csrf-shim>(function(){var T=' . json_encode(csrf_token()) . ';'
                . 'function same(u){try{return new URL(u,location.href).origin===location.origin}catch(e){return true}}'
                . 'var f=window.fetch;if(f){window.fetch=function(i,o){o=o||{};var u=(typeof i==="string")?i:(i&&i.url)||"";'
                . 'var m=((o.method||(i&&i.method)||"GET")+"").toUpperCase();'
                . 'if(m!=="GET"&&m!=="HEAD"&&same(u)){var h=new Headers(o.headers||(i&&i.headers)||{});if(!h.has("X-CSRF-Token"))h.set("X-CSRF-Token",T);o.headers=h;}'
                . 'return f.call(this,i,o);};}'
                . 'var os=XMLHttpRequest.prototype.open,ss=XMLHttpRequest.prototype.send;'
                . 'XMLHttpRequest.prototype.open=function(m,u){this.__m=(m||"GET").toUpperCase();this.__u=u;return os.apply(this,arguments);};'
                . 'XMLHttpRequest.prototype.send=function(){if(this.__m&&this.__m!=="GET"&&same(this.__u||"")){try{this.setRequestHeader("X-CSRF-Token",T);}catch(e){}}return ss.apply(this,arguments);};'
                . '})();</script>';
            $html = preg_replace('#</head>#i', $shim . '</head>', $html, 1) ?? $html;
        }
        return $html;
    }
    ob_start('csrf_inject_output');
}
