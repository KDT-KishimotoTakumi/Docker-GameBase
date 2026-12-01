<?php
// ==================================================
// ボックスガチャ
// ・ボックスの中身（残数）と、今の当選確率を表示
// ・1回 / 10回 引ける（当たったアイテムの残数が減る）
// ・当たったアイテムは user_items と gacha_histories に登録
// ・ボックスが空になったらリセットできる
// ==================================================
require_once __DIR__ . '/gacha_db.php';

$db = getDb();

// ボックスを用意する（このプレイヤーのボックスがまだなければ、gacha_items の weight の数で作る）
function prepareBox(PDO $db): void
{
    $stmt = $db->prepare('SELECT COUNT(*) FROM box_stocks WHERE user_id = :user_id AND gacha_id = :gacha_id');
    $stmt->execute([':user_id' => USER_ID, ':gacha_id' => GACHA_ID]);
    if ($stmt->fetchColumn() > 0) {
        return;
    }
    $sql = <<<SQL
    INSERT INTO box_stocks (user_id, gacha_id, item_id, remaining)
    SELECT :user_id, gacha_id, item_id, weight
    FROM gacha_items
    WHERE gacha_id = :gacha_id
    SQL;
    $stmt = $db->prepare($sql);
    $stmt->execute([':user_id' => USER_ID, ':gacha_id' => GACHA_ID]);
}

// ボックスを最初の状態に戻す
function resetBox(PDO $db): void
{
    $stmt = $db->prepare('DELETE FROM box_stocks WHERE user_id = :user_id AND gacha_id = :gacha_id');
    $stmt->execute([':user_id' => USER_ID, ':gacha_id' => GACHA_ID]);
    prepareBox($db);
}

// ガチャを $count 回引く。今回の history_id を返す
function drawGacha(PDO $db, int $count): int
{
    $db->beginTransaction();
    try {
        // ボックスの残数を取得（FOR UPDATE：処理中に他から書き換えられないようにする）
        $stmt = $db->prepare(
            'SELECT item_id, remaining FROM box_stocks
             WHERE user_id = :user_id AND gacha_id = :gacha_id
             ORDER BY item_id FOR UPDATE'
        );
        $stmt->execute([':user_id' => USER_ID, ':gacha_id' => GACHA_ID]);
        $stocks = [];
        foreach ($stmt->fetchAll() as $row) {
            $stocks[(int)$row['item_id']] = (int)$row['remaining'];
        }

        if (array_sum($stocks) === 0) {
            throw new RuntimeException('ボックスが空です。リセットしてください。');
        }

        // 今回の history_id（今までの最大 + 1）
        $historyId = (int)$db->query('SELECT COALESCE(MAX(history_id), 0) + 1 FROM gacha_histories')->fetchColumn();

        $insHistory = $db->prepare(
            'INSERT INTO gacha_histories (history_id, user_id, gacha_id, item_id) VALUES (:history_id, :user_id, :gacha_id, :item_id)'
        );
        $insUserItem = $db->prepare('INSERT INTO user_items (user_id, item_id) VALUES (:user_id, :item_id)');
        $updStock = $db->prepare(
            'UPDATE box_stocks SET remaining = remaining - 1
             WHERE user_id = :user_id AND gacha_id = :gacha_id AND item_id = :item_id'
        );

        for ($i = 0; $i < $count; $i++) {
            // ---------- 抽選（資料のロジック） ----------
            // 残数を weight として使う → 当たったものが減るほど、そのアイテムは出にくくなる
            $total = array_sum($stocks);
            if ($total === 0) {
                break; // 途中で空になったら、そこで終わり
            }
            $hit = random_int(1, $total);
            $hitItemId = 0;
            foreach ($stocks as $itemId => $remaining) {
                $total -= $remaining;
                if ($total < $hit) {
                    $hitItemId = $itemId;
                    break;
                }
            }
            // --------------------------------------------

            $stocks[$hitItemId]--; // 残数を1減らす

            $params = [':user_id' => USER_ID, ':gacha_id' => GACHA_ID, ':item_id' => $hitItemId];
            $updStock->execute($params);
            $insHistory->execute($params + [':history_id' => $historyId]);
            $insUserItem->execute([':user_id' => USER_ID, ':item_id' => $hitItemId]);
        }

        $db->commit();
        return $historyId;
    } catch (Throwable $e) {
        $db->rollBack();
        throw $e;
    }
}

// ---------- ボタンが押されたときの処理 ----------
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        prepareBox($db);
        $action = $_POST['action'] ?? '';
        if ($action === 'draw1' || $action === 'draw10') {
            $historyId = drawGacha($db, $action === 'draw10' ? 10 : 1);
            // 結果を表示する画面へ移動（更新ボタンで二重に引かないようにするため）
            header('Location: gacha.php?history_id=' . $historyId);
            exit;
        }
        if ($action === 'reset') {
            resetBox($db);
            header('Location: gacha.php?reset=1');
            exit;
        }
    } catch (RuntimeException $e) {
        $error = $e->getMessage();
    }
}

prepareBox($db);

// ---------- 今回の結果 ----------
$results = [];
$historyId = (int)($_GET['history_id'] ?? 0);
if ($historyId > 0) {
    $stmt = $db->prepare(
        'SELECT i.*
         FROM gacha_histories AS gh
         INNER JOIN items AS i ON gh.item_id = i.item_id
         WHERE gh.history_id = :history_id AND gh.user_id = :user_id
         ORDER BY gh.id'
    );
    $stmt->execute([':history_id' => $historyId, ':user_id' => USER_ID]);
    $results = $stmt->fetchAll();
}

// ---------- ボックスの中身（キャラごと） ----------
$stmt = $db->prepare(
    'SELECT i.item_id, i.title, i.item_name, i.rarity, i.attribute, gi.weight, bs.remaining
     FROM box_stocks AS bs
     INNER JOIN items AS i ON bs.item_id = i.item_id
     INNER JOIN gacha_items AS gi ON bs.gacha_id = gi.gacha_id AND bs.item_id = gi.item_id
     WHERE bs.user_id = :user_id AND bs.gacha_id = :gacha_id
     ORDER BY i.rarity_rank, i.item_id'
);
$stmt->execute([':user_id' => USER_ID, ':gacha_id' => GACHA_ID]);
$box = $stmt->fetchAll();
$totalRemaining = array_sum(array_column($box, 'remaining'));
$totalFirst     = array_sum(array_column($box, 'weight'));

// ---------- ボックスの中身（レアリティごとの合計） ----------
$stmt = $db->prepare(
    'SELECT i.rarity, SUM(gi.weight) AS first_total, SUM(bs.remaining) AS remaining_total
     FROM box_stocks AS bs
     INNER JOIN items AS i ON bs.item_id = i.item_id
     INNER JOIN gacha_items AS gi ON bs.gacha_id = gi.gacha_id AND bs.item_id = gi.item_id
     WHERE bs.user_id = :user_id AND bs.gacha_id = :gacha_id
     GROUP BY i.rarity, i.rarity_rank
     ORDER BY i.rarity_rank'
);
$stmt->execute([':user_id' => USER_ID, ':gacha_id' => GACHA_ID]);
$byRarity = $stmt->fetchAll();

// 確率を % で表示する
function rate(int $n, int $total): string
{
    return $total > 0 ? number_format($n / $total * 100, 2) . ' %' : '-';
}

pageHeader('ボックスガチャ');
?>

<?php if ($error !== ''): ?>
  <p class="msg"><?= h($error) ?></p>
<?php endif; ?>
<?php if (isset($_GET['reset'])): ?>
  <p class="ok">ボックスをリセットしました。</p>
<?php endif; ?>

<?php if (count($results) > 0): ?>
  <h2>ガチャ結果（<?= count($results) ?>回）</h2>
  <style>
    /* 裏面と表面を重ねて、Y軸で回転させる */
    .results { perspective: 800px; }
    .results.single { grid-template-columns: 124px; }
    .flip { position: relative; width: 124px; height: 176px; transform-style: preserve-3d;
            animation: flip 0.6s ease forwards; animation-delay: var(--delay); }
    .flip.open { animation: none; transform: rotateY(180deg); }
    @keyframes flip { to { transform: rotateY(180deg); } }
    .flip .ccard, .flip .back { position: absolute; inset: 0; backface-visibility: hidden; }
    .flip .ccard { transform: rotateY(180deg); }
    .flip .back  { border-radius: 8px; background: #334; color: #fff; font-size: 2.4em; border: 3px solid #556;
                   display: flex; align-items: center; justify-content: center; }
    @media (prefers-reduced-motion: reduce) { .flip { animation-duration: 0.01s; } }
  </style>

  <div class="cards results<?= count($results) === 1 ? ' single' : '' ?>" id="results">
    <?php foreach ($results as $i => $r): ?>
    <div class="flip" style="--delay: <?= 0.3 + $i * 0.35 ?>s">
      <div class="back">?</div>
      <?= cardHtml($r) ?>
    </div>
    <?php endforeach; ?>
  </div>
  <button type="button" onclick="document.querySelectorAll('#results .flip').forEach(c => c.classList.add('open'))">すべてめくる</button>
  <p>当たったキャラは <a href="my_items.php">所持キャラ</a> に追加されました。<a href="team.php">チーム編成</a> で使えます。</p>
<?php endif; ?>

<form method="post">
  <?php if ($totalRemaining > 0): ?>
    <button type="submit" name="action" value="draw1">1回引く</button>
    <button type="submit" name="action" value="draw10">10回引く</button>
  <?php else: ?>
    <p class="msg">ボックスが空になりました。</p>
  <?php endif; ?>
  <button type="submit" name="action" value="reset">ボックスをリセット</button>
</form>

<h2>ボックスの中身（残り <?= h($totalRemaining) ?> / <?= h($totalFirst) ?> 体）</h2>

<h3>レアリティごと</h3>
<table>
  <tr><th>レアリティ</th><th>最初の数</th><th>残数</th><th>今の当選確率</th></tr>
  <?php foreach ($byRarity as $r): ?>
  <tr>
    <td><?= rarityLabel($r['rarity']) ?></td>
    <td><?= h($r['first_total']) ?></td>
    <td><?= h($r['remaining_total']) ?></td>
    <td><?= rate((int)$r['remaining_total'], $totalRemaining) ?></td>
  </tr>
  <?php endforeach; ?>
</table>

<h3>キャラクターごと</h3>
<table>
  <tr><th>レアリティ</th><th>属性</th><th>キャラクター</th><th>最初の数</th><th>残数</th><th>今の当選確率</th></tr>
  <?php foreach ($box as $b): ?>
  <tr>
    <td><?= rarityLabel($b['rarity']) ?></td>
    <td><?= h($b['attribute']) ?></td>
    <td><?= h($b['title']) ?> <?= h($b['item_name']) ?></td>
    <td><?= h($b['weight']) ?></td>
    <td><?= h($b['remaining']) ?></td>
    <td><?= rate((int)$b['remaining'], $totalRemaining) ?></td>
  </tr>
  <?php endforeach; ?>
</table>

<?php pageFooter(); ?>
