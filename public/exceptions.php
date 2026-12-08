<?php
/**
 * 兆远物流调度系统 - 异常件处理（列表 + 新建表单）
 */

require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../app/layout.php';

require_login();

$errors = [];
$notice = '';

$createdNo = query_param('created');
if ($createdNo !== '') {
    $notice = '异常单 ' . $createdNo . ' 已登记，请按调度制度跟进。';
}

$message = query_param('msg');
if ($message !== '') {
    $notice = $message;
}

// 新建异常单（POST + CSRF）/ 更新处理进度
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();

    if (post_param('action') === 'progress') {
        $result = exception_flow($pdo, (int)post_param('id'), post_param('progress'));
        header('Location: /exceptions.php?msg=' . urlencode($result['message']) . ($result['ok'] ? '' : '&err=1'));
        exit;
    }

    $waybillNo = post_param('waybill_no');
    $type = post_param('type');
    $handler = post_param('handler');
    $remark = post_param('remark');

    if ($waybillNo === '') {
        $errors[] = '请选择关联运单。';
    } else {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM waybills WHERE waybill_no = :no');
        $stmt->execute([':no' => $waybillNo]);
        if ((int)$stmt->fetchColumn() === 0) {
            $errors[] = '所选运单不存在，请重新选择。';
        }
    }

    if ($type === '') {
        $errors[] = '请选择异常类型。';
    }

    if ($handler === '') {
        $errors[] = '请填写处理责任人。';
    }

    if (mb_strlen($remark) > 200) {
        $errors[] = '异常说明不得超过 200 字。';
    }

    if (!$errors) {
        $dayPrefix = 'YC-' . date('Y') . '-' . date('md') . '-';
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM exceptions WHERE exception_no LIKE :p");
        $stmt->execute([':p' => $dayPrefix . '%']);
        $seq = (int)$stmt->fetchColumn() + 1;

        do {
            $exceptionNo = $dayPrefix . str_pad((string)$seq, 2, '0', STR_PAD_LEFT);
            $stmt = $pdo->prepare('SELECT COUNT(*) FROM exceptions WHERE exception_no = :no');
            $stmt->execute([':no' => $exceptionNo]);
            $exists = (int)$stmt->fetchColumn() > 0;
            $seq++;
        } while ($exists);

        $stmt = $pdo->prepare(
            'INSERT INTO exceptions (exception_no, waybill_no, type, reported_at, progress, handler, remark, created_at)
             VALUES (:no, :waybill, :type, :reported, :progress, :handler, :remark, :created)'
        );
        $stmt->execute([
            ':no' => $exceptionNo,
            ':waybill' => $waybillNo,
            ':type' => $type,
            ':reported' => date('Y-m-d H:i'),
            ':progress' => '待处理',
            ':handler' => $handler,
            ':remark' => $remark,
            ':created' => date('Y-m-d H:i:s'),
        ]);

        header('Location: /exceptions.php?created=' . urlencode($exceptionNo));
        exit;
    }
}

$keyword = query_param('keyword');
$typeFilter = query_param('type');
$progress = query_param('progress');

$where = [];
$params = [];

if ($keyword !== '') {
    $where[] = '(exception_no LIKE :kw OR waybill_no LIKE :kw)';
    $params[':kw'] = '%' . $keyword . '%';
}
if ($typeFilter !== '') {
    $where[] = 'type = :type';
    $params[':type'] = $typeFilter;
}
if ($progress !== '') {
    $where[] = 'progress = :progress';
    $params[':progress'] = $progress;
}

$sql = 'SELECT * FROM exceptions';
if ($where) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' ORDER BY reported_at DESC, id DESC LIMIT 200';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$typeOptions = ['运输延误', '单证不符', '货物短少', '外包装破损', '温控异常', '车辆故障', '客户拒收', '在途滞留', '路线偏离', '装载超限'];
$stmt = $pdo->prepare('SELECT display_name FROM users ORDER BY id');
$stmt->execute();
$handlerOptions = $stmt->fetchAll(PDO::FETCH_COLUMN);

// 可关联运单（未闭环优先）
$stmt = $pdo->prepare(
    "SELECT waybill_no, origin, destination, status FROM waybills ORDER BY CASE status WHEN '异常滞留' THEN 0 WHEN '运输中' THEN 1 ELSE 2 END, depart_time DESC LIMIT 40"
);
$stmt->execute();
$waybillOptions = $stmt->fetchAll();

render_header('异常件处理', 'exceptions');
?>
<?php if ($notice !== ''): ?>
<div class="alert<?= query_param('err') === '1' ? '' : ' ok' ?>"><?= e($notice) ?></div>
<?php endif; ?>
<?php if ($errors): ?>
<div class="alert">
    <?php foreach ($errors as $item): ?>
    <div><?= e($item) ?></div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<div class="grid grid-4" style="margin-bottom:16px;">
    <div class="stat">
        <p class="stat-label">异常单总数</p>
        <p class="stat-value"><?= count($rows) ?><span class="unit">单</span></p>
    </div>
    <div class="stat is-amber">
        <p class="stat-label">待处理</p>
        <p class="stat-value"><?= count(array_filter($rows, static fn($r) => $r['progress'] === '待处理')) ?><span class="unit">单</span></p>
    </div>
    <div class="stat">
        <p class="stat-label">处理中</p>
        <p class="stat-value"><?= count(array_filter($rows, static fn($r) => $r['progress'] === '处理中')) ?><span class="unit">单</span></p>
    </div>
    <div class="stat is-danger">
        <p class="stat-label">已闭环</p>
        <p class="stat-value"><?= count(array_filter($rows, static fn($r) => $r['progress'] === '已闭环')) ?><span class="unit">单</span></p>
    </div>
</div>

<div class="two-col" style="grid-template-columns:minmax(0,1fr) minmax(0,1.5fr);">
    <div class="card">
        <div class="card-head">
            <h2>登记异常件</h2>
            <span class="muted">30 分钟内响应</span>
        </div>
        <div class="card-body">
            <form method="post" action="/exceptions.php" autocomplete="off">
                <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                <div class="form-grid" style="grid-template-columns:1fr;">
                    <div class="form-field">
                        <label for="waybill_no">关联运单<em>*</em></label>
                        <select id="waybill_no" name="waybill_no" required>
                            <option value="">请选择运单</option>
                            <?php foreach ($waybillOptions as $item): ?>
                            <option value="<?= e($item['waybill_no']) ?>"<?= post_param('waybill_no') === $item['waybill_no'] ? ' selected' : '' ?>>
                                <?= e($item['waybill_no']) ?> · <?= e($item['origin']) ?>→<?= e($item['destination']) ?> · <?= e($item['status']) ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-field">
                        <label for="type">异常类型<em>*</em></label>
                        <select id="type" name="type" required>
                            <option value="">请选择类型</option>
                            <?php foreach ($typeOptions as $item): ?>
                            <option value="<?= e($item) ?>"<?= post_param('type') === $item ? ' selected' : '' ?>><?= e($item) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-field">
                        <label for="handler">处理责任人<em>*</em></label>
                        <select id="handler" name="handler" required>
                            <option value="">请选择责任人</option>
                            <?php foreach ($handlerOptions as $item): ?>
                            <option value="<?= e($item) ?>"<?= post_param('handler') === $item ? ' selected' : '' ?>><?= e($item) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-field">
                        <label for="remark">异常说明</label>
                        <textarea id="remark" name="remark" maxlength="200" placeholder="简要说明发生时间、地点与现场情况"><?= e(post_param('remark')) ?></textarea>
                    </div>
                </div>
                <div class="form-actions">
                    <button type="submit" class="btn btn-amber">提交登记</button>
                    <span class="help">提交后异常单进入待处理状态</span>
                </div>
            </form>
        </div>
    </div>

    <div>
        <form class="toolbar" method="get" action="/exceptions.php">
            <div class="field grow">
                <label for="keyword">异常单号 / 运单号</label>
                <input type="text" id="keyword" name="keyword" value="<?= e($keyword) ?>" placeholder="如 YC-2026-09">
            </div>
            <div class="field">
                <label for="type_filter">异常类型</label>
                <select id="type_filter" name="type">
                    <option value="">全部类型</option>
                    <?php foreach ($typeOptions as $item): ?>
                    <option value="<?= e($item) ?>"<?= $typeFilter === $item ? ' selected' : '' ?>><?= e($item) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field">
                <label for="progress">处理进度</label>
                <select id="progress" name="progress">
                    <option value="">全部进度</option>
                    <?php foreach (['待处理', '处理中', '已闭环'] as $item): ?>
                    <option value="<?= e($item) ?>"<?= $progress === $item ? ' selected' : '' ?>><?= e($item) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button type="submit" class="btn">筛选</button>
            <a class="btn btn-ghost" href="/exceptions.php">重置</a>
        </form>

        <div class="table-wrap">
            <table class="data">
                <thead>
                    <tr>
                        <th>异常单号</th>
                        <th>运单号</th>
                        <th>类型</th>
                        <th>上报时间</th>
                        <th>异常说明</th>
                        <th>处理进度</th>
                        <th>责任人</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!$rows): ?>
                    <tr>
                        <td colspan="7">
                            <div class="empty">
                                <strong>没有符合条件的异常单</strong>
                                请调整筛选条件后重试
                            </div>
                        </td>
                    </tr>
                    <?php endif; ?>
                    <?php foreach ($rows as $row): ?>
                    <tr>
                        <td class="mono"><?= e($row['exception_no']) ?></td>
                        <td class="mono sub"><?= e($row['waybill_no']) ?></td>
                        <td><?= e($row['type']) ?></td>
                        <td class="mono sub"><?= e($row['reported_at']) ?></td>
                        <td class="sub" style="max-width:280px;white-space:normal;line-height:1.6;"><?= e($row['remark'] !== '' ? $row['remark'] : '—') ?></td>
                        <td>
                            <div class="row-actions" style="justify-content:flex-start;">
                                <span class="badge <?= e(status_class((string)$row['progress'])) ?>"><?= e($row['progress']) ?></span>
                                <form method="post" action="/exceptions.php" class="inline-form">
                                    <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                                    <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                                    <input type="hidden" name="action" value="progress">
                                    <select name="progress" title="更新进度">
                                        <?php foreach (['待处理', '处理中', '已闭环'] as $item): ?>
                                        <option value="<?= e($item) ?>"<?= $row['progress'] === $item ? ' selected' : '' ?>><?= e($item) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <button type="submit" class="btn btn-ghost btn-xs">更新</button>
                                </form>
                            </div>
                        </td>
                        <td class="sub"><?= e($row['handler']) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="pager">
            <span>共 <?= count($rows) ?> 条记录，最多显示 200 条</span>
            <div class="pages">
                <span class="is-current">1</span>
            </div>
        </div>
    </div>
</div>
<?php
render_footer();
