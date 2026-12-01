<?php
// ==================================================
// 結果集計
// gacha_histories を集計して、今までのガチャ結果をまとめる
// ・全体（ガチャを引いた回数・出たキャラの数）
// ・レアリティごと（出た数・実際の割合・ボックス最初の割合）
// ・キャラクターごと（1回も出ていないキャラも表示）
// ・ガチャ1回ごとの履歴（10連ごとの内訳）
// ==================================================
require_once __DIR__ . '/gacha_db.php';

$db = getDb();

// ---------- 全体 ----------
$stmt = $db->prepare(
    'SELECT COUNT(*) AS total_count, COUNT(DISTINCT history_id) AS history_count
     FROM gacha_histories
     WHERE user_id = :user_id AND gacha_id = :gacha_id'
);
$stmt->execute([':user_id' => USER_ID, ':gacha_id' => GACHA_ID]);
$all = $stmt->fetch();
$total = (int)$all['total_count'];

// ---------- レアリティごと ----------
// サブクエリ①：ボックス最初の数（gacha_items の weight）をレアリティごとに合計
// サブクエリ②：出た数（gacha_histories）をレアリティごとに数える
// LEFT OUTER JOIN で、1回も出ていないレアリティも 0 で表示する
$sql = <<<SQL
SELECT w.rarity, w.first_total, COALESCE(h.hit_count, 0) AS hit_count
FROM (
    SELECT i.rarity, i.rarity_rank, SUM(gi.weight) AS first_total
    FROM gacha_items AS gi
    INNER JOIN items AS i ON gi.item_id = i.item_id
    WHERE gi.gacha_id = :gacha_id
    GROUP BY i.rarity, i.rarity_rank
) AS w
LEFT OUTER JOIN (
    SELECT i.rarity, COUNT(*) AS hit_count
    FROM gacha_histories AS gh
    INNER JOIN items AS i ON gh.item_id = i.item_id
    WHERE gh.user_id = :user_id AND gh.gacha_id = :gacha_id2
    GROUP BY i.rarity
) AS h ON w.rarity = h.rarity
ORDER BY w.rarity_rank
SQL;
$stmt = $db->prepare($sql);
$stmt->execute([':gacha_id' => GACHA_ID, ':user_id' => USER_ID, ':gacha_id2' => GACHA_ID]);
$byRarity = $stmt->fetchAll();
$firstAll = array_sum(array_column($byRarity, 'first_total'));

// ---------- キャラクターごと ----------
$sql = <<<SQL
SELECT i.item_id, i.title, i.item_name, i.rarity, i.attribute, gi.weight,
       COUNT(gh.id) AS hit_count
FROM gacha_items AS gi
INNER JOIN items AS i ON gi.item_id = i.item_id
LEFT OUTER JOIN gacha_histories AS gh
       ON gh.item_id = gi.item_id AND gh.gacha_id = gi.gacha_id AND gh.user_id = :user_id
WHERE gi.gacha_id = :gacha_id
GROUP BY i.item_id, i.title, i.item_name, i.rarity, i.rarity_rank, i.attribute, gi.weight
ORDER BY i.rarity_rank, i.item_id
SQL;
$stmt = $db->prepare($sql);
$stmt->execute([':user_id' => USER_ID, ':gacha_id' => GACHA_ID]);
$byChara = $stmt->fetchAll();

// ---------- ガチャ1回ごとの履歴（新しい順） ----------
// SUM(CASE WHEN ...) で、レアリティごとの数を横に並べる
$sql = <<<SQL
SELECT gh.history_id,
       MIN(gh.created_at) AS created_at,
       COUNT(*) AS draw_count,
       SUM(CASE WHEN i.rarity = 'UR'  THEN 1 ELSE 0 END) AS ur,
       SUM(CASE WHEN i.rarity = 'SSR' THEN 1 ELSE 0 END) AS ssr,
       SUM(CASE WHEN i.rarity = 'SR'  THEN 1 ELSE 0 END) AS sr,
       SUM(CASE WHEN i.rarity = 'R'   THEN 1 ELSE 0 END) AS r,
       SUM(CASE WHEN i.rarity = 'N'   THEN 1 ELSE 0 END) AS n
FROM gacha_histories AS gh
INNER JOIN items AS i ON gh.item_id = i.item_id
WHERE gh.user_id = :user_id AND gh.gacha_id = :gacha_id
GROUP BY gh.history_id
ORDER BY gh.history_id DESC
SQL;
$stmt = $db->prepare($sql);
$stmt->execute([':user_id' => USER_ID, ':gacha_id' => GACHA_ID]);
$histories = $stmt->fetchAll();

// 割合を % で表示する
function percent(int $n, int $total): string
{
    return $total > 0 ? number_format($n / $total * 100, 2) . ' %' : '-';
}

pageHeader('結果集計');
?>
<style>
  .summary { display: flex; gap: 16px; margin: 12px 0 20px; }
  .box     { border: 1px solid #ddd; border-radius: 8px; padding: 12px 20px; text-align: center; min-width: 120px; }
  .box .num { font-size: 1.8em; font-weight: bold; }
  .box .lbl { color: #666; font-size: 0.85em; }
  .bar     { display: inline-block; height: 10px; background: #8a7fd6; vertical-align: middle; border-radius: 2px; }
  td.num   { text-align: right; }
  .zero    { color: #bbb; }
</style>

<?php if ($total === 0): ?>
  <p>まだガチャを引いていません。<a href="gacha.php">ガチャを引く</a></p>
<?php else: ?>

<h2>全体</h2>
<div class="summary">
  <div class="box"><div class="num"><?= h($all['history_count']) ?></div><div class="lbl">ガチャを引いた回数</div></div>
  <div class="box"><div class="num"><?= h($total) ?></div><div class="lbl">出たキャラの数</div></div>
  <?php foreach ($byRarity as $r): if (in_array($r['rarity'], ['UR', 'SSR'], true)): ?>
    <div class="box"><div class="num"><?= rarityLabel($r['rarity']) ?> <?= h($r['hit_count']) ?></div><div class="lbl"><?= h($r['rarity']) ?> が出た数</div></div>
  <?php endif; endforeach; ?>
</div>

<h2>レアリティごと</h2>
<table>
  <tr><th>レアリティ</th><th>出た数</th><th>実際の割合</th><th>ボックス最初の割合</th><th></th></tr>
  <?php foreach ($byRarity as $r): $hit = (int)$r['hit_count']; ?>
  <tr>
    <td><?= rarityLabel($r['rarity']) ?></td>
    <td class="num"><?= h($hit) ?></td>
    <td class="num"><?= percent($hit, $total) ?></td>
    <td class="num"><?= percent((int)$r['first_total'], $firstAll) ?></td>
    <td><span class="bar" style="width: <?= $total > 0 ? round($hit / $total * 200) : 0 ?>px"></span></td>
  </tr>
  <?php endforeach; ?>
</table>

<h2>キャラクターごと</h2>
<table>
  <tr><th>レアリティ</th><th>属性</th><th>キャラクター</th><th>出た数</th><th>実際の割合</th><th>ボックス最初の割合</th></tr>
  <?php foreach ($byChara as $c): $hit = (int)$c['hit_count']; ?>
  <tr class="<?= $hit === 0 ? 'zero' : '' ?>">
    <td><?= rarityLabel($c['rarity']) ?></td>
    <td><?= h($c['attribute']) ?></td>
    <td><?= h($c['title']) ?> <?= h($c['item_name']) ?></td>
    <td class="num"><?= h($hit) ?></td>
    <td class="num"><?= percent($hit, $total) ?></td>
    <td class="num"><?= percent((int)$c['weight'], $firstAll) ?></td>
  </tr>
  <?php endforeach; ?>
</table>

<h2>ガチャ履歴</h2>
<table>
  <tr><th>履歴ID</th><th>日時</th><th>回数</th><th>UR</th><th>SSR</th><th>SR</th><th>R</th><th>N</th><th></th></tr>
  <?php foreach ($histories as $hs): ?>
  <tr>
    <td><?= h($hs['history_id']) ?></td>
    <td><?= h($hs['created_at']) ?></td>
    <td class="num"><?= h($hs['draw_count']) ?></td>
    <td class="num"><?= (int)$hs['ur']  > 0 ? rarityLabel('UR')  . ' ' . h($hs['ur'])  : '<span class="zero">0</span>' ?></td>
    <td class="num"><?= (int)$hs['ssr'] > 0 ? rarityLabel('SSR') . ' ' . h($hs['ssr']) : '<span class="zero">0</span>' ?></td>
    <td class="num"><?= h($hs['sr']) ?></td>
    <td class="num"><?= h($hs['r']) ?></td>
    <td class="num"><?= h($hs['n']) ?></td>
    <td><a href="gacha.php?history_id=<?= h($hs['history_id']) ?>">結果を見る</a></td>
  </tr>
  <?php endforeach; ?>
</table>

<?php endif; ?>

<?php pageFooter(); ?>
