<?php
/*
  php_derivative_solver.php
  Single-file PHP app (for XAMPP) that explains and solves:
  - Derivative (definition & power rule for polynomials)
  - Product rule
  - Quotient rule
  - Chain rule (basic composition like (inner)^n)
  - Function (definition and evaluation)
  - Min/Max (find critical points numerically)

  Usage:
  - Put this file in your XAMPP htdocs folder.
  - Visit http://localhost/php_derivative_solver.php
*/

// Optional: PostgreSQL connection (uncomment and configure if you want to save history)
// try {
//     $db = new PDO("pgsql:host=localhost;port=5432;dbname=mathdb", "postgres", "yourpassword");
// } catch (Exception $e) {
//     $db = null; // continue without DB
// }

function sanitize_input($s) {
    $s = trim($s);
    $s = preg_replace('/[\x00-\x1F\x7F]/u','',$s);
    return $s;
}

function to_php_expr($expr) {
    $e = $expr;
    $e = str_replace('^', '**', $e);
    $e = preg_replace('/(\d)(\s*)([a-zA-Z(])/','\1*\3',$e);
    $e = preg_replace('/(\))(\s*)([a-zA-Z(0-9])/','\1*\3',$e);
    $e = preg_replace('/\bln\b/','log',$e);
    return $e;
}

function safe_eval($php_expr, $x_val) {
    $allowed_funcs = ['sin','cos','tan','asin','acos','atan','sqrt','exp','log','abs','pow'];
    $pattern = '/[^0-9\.\+\-\*\/\(\)xXeE\,\s\*\*a-zA-Z]/';
    if (preg_match($pattern, $php_expr)) return null;
    $blacklist = ['system','exec','shell_exec','passthru','`','file_put_contents','fopen','curl','file_get_contents','eval'];
    foreach ($blacklist as $b) if (stripos($php_expr,$b)!==false) return null;
    $code = 'return (' . $php_expr . ');';
    $x = $x_val;
    try {
        $f = function() use ($code, $x, $allowed_funcs) {
            extract(['x'=>$x]);
            return eval($code);
        };
        $val = $f();
        if (!is_finite($val) && !is_numeric($val)) return null;
        return $val;
    } catch (Throwable $t) {
        return null;
    }
}

function numeric_derivative($expr_php, $x) {
    $h = 1e-6;
    $f1 = safe_eval($expr_php, $x + $h);
    $f2 = safe_eval($expr_php, $x - $h);
    if ($f1 === null || $f2 === null) return null;
    return ($f1 - $f2) / (2*$h);
}

function poly_symbolic_derivative($expr) {
    $s = preg_replace('/\s+/', '', $expr);
    $terms = preg_split('/(?=[+-])/', $s);
    $result_terms = [];
    $ok = true;
    foreach ($terms as $t) {
        if ($t === '') continue;
        if (preg_match('/^([+-]?)(\d*\.?\d*)?x(\*\*|\^)?(\d+)?$/i', $t, $m)) {
            $sign = $m[1] === '-' ? -1 : 1;
            $coef = $m[2] === '' ? 1 : floatval($m[2]);
            $exp = isset($m[4]) && $m[4] !== '' ? intval($m[4]) : 1;
            $new_coef = $sign * $coef * $exp;
            $new_exp = $exp - 1;
            if ($new_exp == 0) $result_terms[] = ($new_coef == (int)$new_coef ? intval($new_coef) : $new_coef);
            else if ($new_exp == 1) $result_terms[] = ($new_coef == (int)$new_coef ? intval($new_coef) : $new_coef) . 'x';
            else $result_terms[] = ($new_coef == (int)$new_coef ? intval($new_coef) : $new_coef) . 'x^' . $new_exp;
        } else if (preg_match('/^([+-]?\d+\.?\d*)$/', $t, $m)) {
            continue;
        } else {
            $ok = false; break;
        }
    }
    if (!$ok) return false;
    if (count($result_terms) == 0) return '0';
    $out = '';
    foreach ($result_terms as $rt) {
        if ($out === '') $out = $rt;
        else $out .= $rt[0] === '-' ? $rt : '+' . $rt;
    }
    return $out;
}

function derivative_steps($topic, $raw_expr) {
    $expr_orig = sanitize_input($raw_expr);
    $expr_php = to_php_expr($expr_orig);
    $steps = [];

    switch ($topic) {
        case 'definition':
            $steps[] = "Meaning: The derivative of f(x) at x is the instantaneous rate of change: f'(x) = lim_{h->0} (f(x+h)-f(x))/h.";
            $steps[] = "Formula: f'(x) = lim_{h->0} (f(x+h)-f(x))/h.";
            break;
        case 'power':
            $steps[] = "Meaning: Power rule gives derivative of x^n: d/dx x^n = n x^{n-1}.";
            $sym = poly_symbolic_derivative($expr_php);
            if ($sym !== false) {
                $steps[] = "We detected a polynomial. Using power rule term-by-term.";
                $steps[] = "Original: $expr_orig";
                $steps[] = "Derivative: $sym";
            } else {
                $steps[] = "Could not symbolically parse as polynomial. We'll compute numeric derivative instead.";
                $steps[] = "Converted expression for evaluation: $expr_php";
            }
            break;
        case 'product':
            $steps[] = "Meaning: Product rule: (fg)' = f'g + fg'.";
            $parts = [];
            if (preg_match('/^\((.+)\)\s*\((.+)\)$/', $expr_orig, $m)) $parts = [$m[1], $m[2]];
            else if (strpos($expr_orig, '*') !== false) $parts = preg_split('/\*/', $expr_orig);
            if (count($parts) >= 2) {
                $f = trim($parts[0]); $g = trim($parts[1]);
                $steps[] = "Let f(x) = $f and g(x) = $g.";
                $steps[] = "Compute f'(x) and g'(x):";
                $f_php = to_php_expr($f); $g_php = to_php_expr($g);
                $f_sym = poly_symbolic_derivative($f_php);
                $g_sym = poly_symbolic_derivative($g_php);
                $steps[] = $f_sym !== false ? "f'(x) = $f_sym" : "f'(x) unavailable symbolically.";
                $steps[] = $g_sym !== false ? "g'(x) = $g_sym" : "g'(x) unavailable symbolically.";
                $steps[] = $f_sym !== false && $g_sym !== false ? "Derivative = ($f_sym)*($g) + ($f)*($g_sym)" : "Final symbolic derivative unavailable.";
            } else $steps[] = "Could not detect two multiplicative factors. Use (f(x))(g(x)) or f(x)*g(x).";
            break;
        case 'quotient':
            $steps[] = "Meaning: Quotient rule: (f/g)' = (f'g - fg')/g^2.";
            if (preg_match('/^\((.+)\)\s*\/\s*\((.+)\)$/', $expr_orig, $m)) {
                $f = trim($m[1]); $g = trim($m[2]);
            } else if (strpos($expr_orig, '/') !== false) list($f,$g)=explode('/', $expr_orig,2);
            else $f = null;
            if ($f!==null) {
                $steps[] = "Let f(x) = $f and g(x) = $g.";
                $f_php = to_php_expr($f); $g_php = to_php_expr($g);
                $f_sym = poly_symbolic_derivative($f_php);
                $g_sym = poly_symbolic_derivative($g_php);
                $steps[] = $f_sym !== false ? "f'(x) = $f_sym" : "f'(x) unavailable symbolically.";
                $steps[] = $g_sym !== false ? "g'(x) = $g_sym" : "g'(x) unavailable symbolically.";
                if ($f_sym!==false && $g_sym!==false) $steps[] = "Derivative = ($f_sym)*($g) - ($f)*($g_sym) / ($g)^2";
                else $steps[] = "Final symbolic derivative unavailable; use numeric method.";
            } else $steps[] = "Could not parse as quotient. Use (f(x))/(g(x)) or f(x)/g(x).";
            break;
        case 'chain':
            $steps[] = "Meaning: Chain rule: If y = f(g(x)), then dy/dx = f'(g(x)) * g'(x).";
            if (preg_match('/^\((.+)\)\s*\^\s*(\d+)$/', $expr_orig, $m)) {
                $inner = $m[1]; $n = intval($m[2]);
                $steps[] = "Detected form (g(x))^n where g(x) = $inner and n = $n.";
                $steps[] = "f(u) = u^$n => f'(u) = $n u^".($n-1).".";
                $g_php = to_php_expr($inner);
                $g_sym = poly_symbolic_derivative($g_php);
                $steps[] = $g_sym !== false ? "g'(x) = $g_sym" : "g'(x) symbolic unavailable; numeric derivative needed.";
                $steps[] = "By chain rule: derivative = $n * ($inner)^".($n-1)." * g'(x)";
                if ($g_sym !== false) $steps[] = "Explicit: derivative = $n * ($inner)^".($n-1)." * ($g_sym)";
            } else {
                $steps[] = "Could not detect simple (g(x))^n pattern. Use explicit (2x^3+4x+3)^3 format.";
            }
            break;
        case 'minmax':
            $steps[] = "Meaning: To find local minima/maxima, solve f'(x)=0 and classify using f''(x).";
            $steps[] = "Converted expression: $expr_php";
            $steps[] = "We'll attempt numeric root finding using sampled grid and bisection.";
            break;
        default:
            $steps[] = "Unknown topic";
    }

    return ['steps'=>$steps, 'expr_php'=>$expr_php, 'expr_orig'=>$expr_orig];
}

function numeric_derivative_func($func, $x) {
    $h=1e-6;
    return ($func($x+$h)-$func($x-$h))/(2*$h);
}

function find_roots_bisection($expr_php, $xmin=-50, $xmax=50, $steps=2000, $tol=1e-6) {
    $roots = [];
    $dx = ($xmax-$xmin)/$steps;
    $prev_x = $xmin; $prev_val = numeric_derivative($expr_php,$prev_x);
    if ($prev_val===null) return $roots;
    for ($i=1;$i<=$steps;$i++) {
        $x = $xmin+$i*$dx;
        $val = numeric_derivative($expr_php,$x);
        if ($val===null) continue;
        if ($prev_val*$val<0) {
            $a=$prev_x; $b=$x; $fa=$prev_val; $fb=$val;
            for ($k=0;$k<60;$k++) {
                $m=($a+$b)/2; $fm=numeric_derivative($expr_php,$m);
                if ($fm===null) break;
                if (abs($fm)<$tol){$a=$b=$m; break;}
                if ($fa*$fm<0){$b=$m;$fb=$fm;} else {$a=$m;$fa=$fm;}
            }
            $roots[]=($a+$b)/2;
        }
        $prev_x=$x; $prev_val=$val;
    }
    $uniq=[];
    foreach ($roots as $r) {
        $found=false; foreach ($uniq as $u) if (abs($u-$r)<1e-4){$found=true; break;}
        if (!$found) $uniq[]=$r;
    }
    sort($uniq);
    return $uniq;
}

// Handle form
$topic = $_POST['topic'] ?? 'definition';
$expr = $_POST['expression'] ?? '';
$xval = isset($_POST['xval']) && $_POST['xval']!=='' ? floatval($_POST['xval']) : null;

$result = null;
if ($_SERVER['REQUEST_METHOD']==='POST') {
    $result = derivative_steps($topic,$expr);
    if ($topic==='minmax') {
        $roots = find_roots_bisection($result['expr_php'],-50,50,3000);
        $minmax = [];
        foreach ($roots as $r) {
            $h=1e-5;
            $fpp = (numeric_derivative($result['expr_php'],$r+$h)-numeric_derivative($result['expr_php'],$r-$h))/(2*$h);
            $fx = safe_eval($result['expr_php'],$r);
            $type='inconclusive';
            if ($fpp!==null){if($fpp>0)$type='local minimum'; else if($fpp<0)$type='local maximum';}
            $minmax[]=['x'=>$r,'f(x)'=>$fx,'f"(x)'=>$fpp,'type'=>$type];
        }
        $result['minmax']=$minmax;
    }
    if ($xval!==null && $result) {
        $expr_php=$result['expr_php'];
        $eval=safe_eval($expr_php,$xval);
        $dnum=numeric_derivative($expr_php,$xval);
        $result['eval_at_x']=['x'=>$xval,'f(x)'=>$eval,"f'(x)"=>$dnum];
    }
}
?>
<!doctype html>
<html>
<head>
<meta charset="utf-8">
<title>Derivative & Calculus Step-by-Step (PHP + XAMPP)</title>
<style>
body{font-family:system-ui,Segoe UI,Roboto,Arial;margin:20px;background:#f7f7f9}
.card{background:#fff;padding:16px;border-radius:8px;box-shadow:0 2px 8px rgba(0,0,0,0.06);max-width:1000px;margin:auto}
textarea,input,select{width:100%;padding:8px;margin:6px 0;border-radius:6px;border:1px solid #ddd}
pre{background:#111;color:#e6e6e6;padding:12px;border-radius:6px;overflow:auto}
</style>
</head>
<body>
<div class="card">
<h1>Derivative & Calculus Step-by-Step</h1>
<form method="post">
<label>Choose topic</label>
<select name="topic">
<option value="definition" <?= $topic=='definition'?'selected':'' ?>>Derivative (definition)</option>
<option value="power" <?= $topic=='power'?'selected':'' ?>>Derivative — Power rule / Polynomials</option>
<option value="product" <?= $topic=='product'?'selected':'' ?>>Product rule</option>
<option value="quotient" <?= $topic=='quotient'?'selected':'' ?>>Quotient rule</option>
<option value="chain" <?= $topic=='chain'?'selected':'' ?>>Chain rule</option>
<option value="minmax" <?= $topic=='minmax'?'selected':'' ?>>Min / Max (critical points)</option>
</select>
<label>Function (enter using x, use ^ for power). Examples: (2x^3+4x+3)^3, (x^2+1)/(x-3), (x^3+2)(x^2-x+4), 2x^3-4x</label>
<textarea name="expression" rows="3"><?= htmlspecialchars($expr) ?></textarea>
<label>Optionally evaluate at x =</label>
<input type="text" name="xval" value="<?= $xval ?? '' ?>" />
<div style="text-align:right;margin-top:8px"><button type="submit">Explain & Solve</button></div>
</form>

<?php if($result): ?>
<h2>Step-by-step</h2>
<?php foreach($result['steps'] as $st): ?>
<p><?= htmlspecialchars($st) ?></p>
<?php endforeach; ?>

<h3>Converted expression (for evaluation)</h3>
<pre><?= htmlspecialchars($result['expr_php']) ?></pre>

<?php if(isset($result['eval_at_x'])): ?>
<h3>Evaluation at x = <?= htmlspecialchars($result['eval_at_x']['x']) ?></h3>
<pre>f(x) = <?= htmlspecialchars($result['eval_at_x']['f(x)']) ?>
f'(x) ≈ <?= htmlspecialchars($result['eval_at_x']["f'(x)"]) ?></pre>
<?php endif; ?>

<?php if(isset($result['minmax'])): ?>
<h3>Critical points (numeric)</h3>
<?php if(count($result['minmax'])==0): ?><p>No critical points found in search interval.</p><?php else: ?>
<table border="1" cellpadding="6" style="border-collapse:collapse">
<tr><th>x</th><th>f(x)</th><th>f''(x)</th><th>type</th></tr>
<?php foreach($result['minmax'] as $m): ?>
<tr>
<td><?= htmlspecialchars(round($m['x'],6)) ?></td>
<td><?= htmlspecialchars(round($m['f(x)'],6)) ?></td>
<td><?= htmlspecialchars(round($m['f"(x)'],6)) ?></td>
<td><?= htmlspecialchars($m['type']) ?></td>
</tr>
<?php endforeach; ?>
</table>
<?php endif; ?>
<?php endif; ?>

<hr/>
<p style="font-size:0.9em;color:#555">Notes: This script attempts symbolic parsing only for simple polynomials and simple patterns like (g(x))^n and (f)(g) or f/g. For other expressions it uses numeric derivative approximations. Use locally and be careful with input on public servers.</p>
<?php endif; ?>
</div>
</body>
</html>
