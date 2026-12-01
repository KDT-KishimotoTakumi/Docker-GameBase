<?php
// ==================================================
// 所持キャラ
// ・キャラごとに1枚のカードで表示（同じキャラは「×所持数」）
// ・1体ずつの一覧（チームに入っているかも表示）
// ==================================================
require_once __DIR__ . '/gacha_db.php';

$db = getDb();

// キャラごとの所持数（GROUP BY）。レアリティの高い順
$stmt = $db->prepare(
    'SELECT i.*, COUNT(ui.id) AS item_count
     FROM user_items AS ui
     INNER JOIN items AS i ON ui.item_id = i.item_id
     WHERE ui.user_id = :user_id
     GROUP BY i.item_id
     ORDER BY i.rarity_rank, i.item_id'
);
$stmt->execute([':user_id' => USER_ID]);
$summary = $stmt->fetchAll();

// 1体ずつの一覧（チームに入っているかも LEFT OUTER JOIN で取る）
$stmt = $db->prepare(
    'SELECT ui.id, ui.created_at, i.title, i.item_name, i.rarity, i.attribute, i.hp, i.atk, ut.slot
     FROM user_items AS ui
     INNER JOIN items AS i ON ui.item_id = i.item_id
     LEFT OUTER JOIN user_teams AS ut ON ui.id = ut.user_item_id AND ut.user_id = ui.user_id
     WHERE ui.user_id = :user_id
     ORDER BY i.rarity_rank, i.item_id, ui.id'
);
$stmt->execute([':user_id' => USER_ID]);
$list = $stmt->fetchAll();

pageHeader('所持キャラ');
?>

<?php if (count($list) === 0): ?>
  <p>まだキャラを持っていません。<a href="gacha.php">ガチャを引く</a></p>
<?php else: ?>
  <h2>キャラクター（<?= count($summary) ?>種類 / <?= count($list) ?>体）</h2>
  <div class="cards">
    <?php foreach ($summary as $c): ?>
      <?= cardHtml($c, '×' . $c['item_count']) ?>
    <?php endforeach; ?>
  </div>

  <h2>1体ずつの一覧</h2>
  <table>
    <tr><th>ID</th><th>レアリティ</th><th>属性</th><th>キャラクター</th><th>HP</th><th>ATK</th><th>入手日時</th><th>チーム</th></tr>
    <?php foreach ($list as $row): ?>
    <tr>
      <td><?= h($row['id']) ?></td>
      <td><?= rarityLabel($row['rarity']) ?></td>
      <td><?= h($row['attribute']) ?></td>
      <td><?= h($row['title']) ?> <?= h($row['item_name']) ?></td>
      <td><?= h($row['hp']) ?></td>
      <td><?= h($row['atk']) ?></td>
      <td><?= h($row['created_at']) ?></td>
      <td><?= $row['slot'] !== null ? ((int)$row['slot'] === 1 ? 'リーダー' : '枠' . h($row['slot'])) : '' ?></td>
    </tr>
    <?php endforeach; ?>
  </table>
<?php endif; ?>

<?php pageFooter(); ?>
