<?php
/**
 * A compact list + add/edit screen for master data and document registers.
 *
 * $cfg: title, subtitle, table, view (permission), manage (permission), nav (callable),
 *   fields  => column => [label, type(text|number|date|textarea|select), options(array|SQL "SELECT id,label"), required]
 *   list    => SQL returning `id` plus the listed columns
 *   columns => column => label  (a column named status is shown as a badge)
 *   number  => [column, sequence key, prefix]      auto document number on insert
 *   insert  => [column => value]                   extra values on insert
 *   format  => column => fn(value, row): html
 *   links   => fn(row): html                       extra links in the row
 *   steps   => [[label, [from statuses], to status, permission, [column => value]]]
 *   after_insert => fn(id, values)                 runs in the same transaction
 *   editable => bool (default true)
 */
function register_page(array $cfg): void
{
    if (!can($cfg['view']) && !can($cfg['manage'])) require_permission($cfg['view']);
    $manage = can($cfg['manage']);
    $table = $cfg['table'];
    $self = strtok($_SERVER['REQUEST_URI'], '?');
    $keep = array_diff_key($_GET, ['edit' => 1, 'new' => 1]);
    $url = fn(array $extra = []) => $self . (($q = http_build_query(array_filter($extra + $keep, fn($v) => $v !== null))) ? "?$q" : '');
    $editable = $cfg['editable'] ?? true;
    $options = function (array $f): array {
        $o = $f[2] ?? [];
        if (!is_string($o)) return $o;
        return db()->query($o)->fetchAll(PDO::FETCH_KEY_PAIR);
    };

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        verify_csrf();
        try {
            if (input($_POST, 'action') === 'step') {
                $step = $cfg['steps'][input_int($_POST, 'step', -1)] ?? null;
                if (!$step) throw new RuntimeException('Unknown action.');
                if (!can($step[3])) throw new RuntimeException('You do not have permission to do that.');
                $set = ['status' => $step[2]] + ($step[4] ?? []);
                $in = implode(',', array_fill(0, count($step[1]), '?'));
                $st = db()->prepare("UPDATE `$table` SET " . implode(', ', array_map(fn($c) => "`$c` = ?", array_keys($set))) . " WHERE id = ? AND status IN ($in)");
                $st->execute(array_merge(array_values($set), [input_int($_POST, 'id')], $step[1]));
                if (!$st->rowCount()) throw new RuntimeException('That record is no longer in a state that allows this.');
                log_activity($table . '_status', "{$cfg['title']} #" . input_int($_POST, 'id') . " → {$step[2]}", $table, input_int($_POST, 'id'));
                flash('success', $step[0] . ' done.');
            } else {
                if (!$manage) throw new RuntimeException('You do not have permission to change these records.');
                $id = input_int($_POST, 'id');
                $values = [];
                foreach ($cfg['fields'] as $col => $f) {
                    $v = input($_POST, $col);
                    if ($v === '' && !empty($f[3])) throw new RuntimeException("{$f[0]} is required.");
                    if ($v !== '' && $f[1] === 'number' && (!is_numeric($v) || (float) $v < 0)) throw new RuntimeException("{$f[0]} must be a number of zero or more.");
                    if ($v !== '' && $f[1] === 'date' && !input_date($_POST, $col)) throw new RuntimeException("{$f[0]} must be a date.");
                    if ($v !== '' && $f[1] === 'select' && !array_key_exists($v, $options($f))) throw new RuntimeException("Choose a valid {$f[0]}.");
                    // Blank means "use the column default" on insert and NULL on edit.
                    if ($v === '' && !$id) continue;
                    $values[$col] = $v === '' ? null : $v;
                }
                mfg_tx(function (PDO $pdo) use ($cfg, $table, $id, $values, $editable) {
                    if ($id) {
                        if (!$editable) throw new RuntimeException('These records cannot be edited.');
                        $pdo->prepare("UPDATE `$table` SET " . implode(', ', array_map(fn($c) => "`$c` = ?", array_keys($values))) . ' WHERE id = ?')->execute(array_merge(array_values($values), [$id]));
                    } else {
                        $values += $cfg['insert'] ?? [];
                        if (!empty($cfg['number'])) $values[$cfg['number'][0]] = next_no($cfg['number'][1], $cfg['number'][2]);
                        $pdo->prepare("INSERT INTO `$table` (" . implode(',', array_map(fn($c) => "`$c`", array_keys($values))) . ') VALUES (' . implode(',', array_fill(0, count($values), '?')) . ')')->execute(array_values($values));
                        $id = (int) $pdo->lastInsertId();
                        if (!empty($cfg['after_insert'])) $cfg['after_insert']($id, $values);
                    }
                    log_activity($table . '_save', "{$cfg['title']} #$id saved", $table, $id);
                });
                flash('success', 'Saved.');
            }
        } catch (RuntimeException $e) {
            flash('error', $e instanceof PDOException ? ($e->getCode() === '23000' ? 'That record already exists or refers to something that does not.' : 'The record could not be saved. Check the values.') : $e->getMessage());
        }
        header('Location: ' . $url());
        exit;
    }

    $editId = $editable && $manage ? input_int($_GET, 'edit') : 0;
    $row = $editId ? mfg_row("SELECT * FROM `$table` WHERE id = :i", [':i' => $editId]) : null;
    $showForm = $manage && ($row || isset($_GET['new']));
    $rows = mfg_fetch($cfg['list']);

    $pageTitle = $cfg['title'];
    require __DIR__ . '/header.php';
    page_header($cfg['title'], $cfg['subtitle'] ?? '', $manage ? '<a class="btn btn-primary" href="' . e($url(['new' => 1])) . '">' . icon('plus', 16) . ' New</a>' : '');
    if (!empty($cfg['nav'])) $cfg['nav']();
    if (!empty($cfg['intro'])) echo $cfg['intro'];

    if ($showForm) {
        echo '<div class="card mb-4"><div class="card-head"><h3>' . ($row ? 'Edit' : 'New') . '</h3></div><form method="post" action="' . e($url()) . '">' . csrf_field() . '<input type="hidden" name="id" value="' . (int) ($row['id'] ?? 0) . '"><div class="form-grid-2">';
        foreach ($cfg['fields'] as $col => $f) {
            $val = $row[$col] ?? ($cfg['defaults'][$col] ?? input($_GET, $col));
            $req = !empty($f[3]) ? ' required' : '';
            echo '<div class="form-group"' . ($f[1] === 'textarea' ? ' style="grid-column:1/-1"' : '') . '><label for="f_' . e($col) . '">' . e($f[0]) . '</label>';
            if ($f[1] === 'textarea') echo '<textarea class="form-control" rows="3" id="f_' . e($col) . '" name="' . e($col) . '"' . $req . '>' . e((string) $val) . '</textarea>';
            elseif ($f[1] === 'select') {
                echo '<select class="form-control" id="f_' . e($col) . '" name="' . e($col) . '"' . $req . '><option value="">Select…</option>';
                foreach ($options($f) as $k => $label) echo '<option value="' . e((string) $k) . '"' . ((string) $k === (string) $val ? ' selected' : '') . '>' . e((string) $label) . '</option>';
                echo '</select>';
            } else echo '<input class="form-control" id="f_' . e($col) . '" name="' . e($col) . '" type="' . e($f[1]) . '"' . ($f[1] === 'number' ? ' step="any" min="0"' : '') . ' value="' . e((string) $val) . '"' . $req . '>';
            echo '</div>';
        }
        echo '</div><button class="btn btn-primary">Save</button> <a class="btn btn-secondary" href="' . e($url()) . '">Cancel</a></form></div>';
    }

    echo '<div class="card flush"><div class="table-wrap"><table class="data-table"><thead><tr>';
    foreach ($cfg['columns'] as $label) echo '<th>' . e($label) . '</th>';
    echo '<th></th></tr></thead><tbody>';
    foreach ($rows as $r) {
        echo '<tr>';
        foreach ($cfg['columns'] as $col => $label) {
            $v = $r[$col] ?? null;
            if (isset($cfg['format'][$col])) echo '<td>' . $cfg['format'][$col]($v, $r) . '</td>';
            elseif ($col === 'status') echo '<td>' . status_badge((string) $v) . '</td>';
            elseif ($v !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $v)) echo '<td class="nowrap">' . e(fmt_date($v)) . '</td>';
            else echo '<td>' . ($v === null || $v === '' ? '<span class="text-muted">—</span>' : e((string) $v)) . '</td>';
        }
        echo '<td class="nowrap">';
        foreach ($cfg['steps'] ?? [] as $i => $step) {
            if (in_array($r['status'] ?? '', $step[1], true) && can($step[3])) {
                echo '<form method="post" action="' . e($url()) . '" style="display:inline">' . csrf_field() . '<input type="hidden" name="action" value="step"><input type="hidden" name="step" value="' . $i . '"><input type="hidden" name="id" value="' . (int) $r['id'] . '"><button class="btn btn-secondary btn-sm">' . e($step[0]) . '</button></form> ';
            }
        }
        if (!empty($cfg['links'])) echo $cfg['links']($r) . ' ';
        if ($editable && $manage) echo '<a class="btn btn-secondary btn-sm" href="' . e($url(['edit' => (int) $r['id']])) . '">Edit</a>';
        echo '</td></tr>';
    }
    echo '</tbody></table>' . ($rows ? '' : empty_state('inbox', 'Nothing here yet')) . '</div></div>';
    require __DIR__ . '/footer.php';
}

// ---- option queries shared by the registers --------------------------
const OPT_CUSTOMERS = 'SELECT id, business_name FROM customers WHERE is_active = 1 ORDER BY business_name';
const OPT_STYLES = "SELECT id, CONCAT(code, ' · ', name) FROM products WHERE item_type = 'style' ORDER BY code";
const OPT_MATERIALS = "SELECT id, CONCAT(code, ' · ', name) FROM products WHERE item_type = 'material' AND is_active = 1 ORDER BY code";
const OPT_ORDERS = "SELECT so.id, CONCAT(so.so_no, ' · ', c.business_name) FROM sales_orders so JOIN customers c ON c.id = so.customer_id WHERE so.status NOT IN ('cancelled','rejected') ORDER BY so.id DESC";
const OPT_EMPLOYEES = "SELECT id, CONCAT(emp_no, ' · ', full_name) FROM employees WHERE status = 'active' ORDER BY emp_no";
const OPT_MODELS = ['cmt' => 'CMT (cut, make, trim)', 'fob' => 'FOB / full package', 'oem' => 'OEM', 'odm' => 'ODM'];
