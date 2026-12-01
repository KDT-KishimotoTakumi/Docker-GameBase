<?php
// ==================================================
// チーム編成
// ・3つの枠に所持キャラをセットする（枠1がリーダー）
// ・同じキャラ（同じ item_id）は2体入れられない
// ・チームの合計HP / 合計ATK を表示
// ==================================================
require_once __DIR__ . '/gacha_db.php';

$db = getDb();
$error   = '';
$message = '';

// ---------- 保存ボタンが押されたときの処理 ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // 選ばれた user_items.id を枠ごとに受け取る（0 = 空き）
    $chosen = [];
    for ($slot = 1; $slot <= TEAM_SIZE; $slot++) {
        $id = (int)($_POST['slot'][$slot] ?? 0);
        if ($id > 0) {
            $chosen[$slot] = $id;
        }
    }

    try {
        if (!isset($chosen[1])) {
            throw new RuntimeException('リーダー（枠1）を選んでください。');
        }

        // 選ばれたキャラが自分のものか確認し、キャラの種類（item_id）を集める
        $check = $db->prepare('SELECT item_id FROM user_items WHERE id = :id AND user_id = :user_id');
        $itemIds = [];
        foreach ($chosen as $id) {
            $check->execute([':id' => $id, ':user_id' => USER_ID]);
            $itemId = $check->fetchColumn();
            if ($itemId === false) {
                throw new RuntimeException('持っていないキャラが選ばれています。');
            }
            $itemIds[] = (int)$itemId;
        }

        // 同じキャラが2体入っていないか
        if (count($itemIds) !== count(array_unique($itemIds))) {
            throw new RuntimeException('同じキャラクターをチームに2体入れることはできません。');
        }

        // 一度全部消してから、選ばれた枠だけ登録し直す
        $db->beginTransaction();
        $stmt = $db->prepare('DELETE FROM user_teams WHERE user_id = :user_id');
        $stmt->execute([':user_id' => USER_ID]);

        $ins = $db->prepare('INSERT INTO user_teams (user_id, slot, user_item_id) VALUES (:user_id, :slot, :user_item_id)');
        foreach ($chosen as $slot => $id) {
            $ins->execute([':user_id' => USER_ID, ':slot' => $slot, ':user_item_id' => $id]);
        }
        $db->commit();
        $message = 'チームを保存しました。';
    } catch (RuntimeException $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        $error = $e->getMessage();
    }
}

// ---------- 今のチーム ----------
$stmt = $db->prepare(
    'SELECT ut.slot, ut.user_item_id, i.*
     FROM user_teams AS ut
     INNER JOIN user_items AS ui ON ut.user_item_id = ui.id
     INNER JOIN items AS i ON ui.item_id = i.item_id
     WHERE ut.user_id = :user_id
     ORDER BY ut.slot'
);
$stmt->execute([':user_id' => USER_ID]);
$team = [];
foreach ($stmt->fetchAll() as $row) {
    $team[(int)$row['slot']] = $row;
}
$totalHp  = array_sum(array_column($team, 'hp'));
$totalAtk = array_sum(array_column($team, 'atk'));

// ---------- 選択肢（所持キャラ全部、レアリティの高い順） ----------
$stmt = $db->prepare(
    'SELECT ui.id, i.title, i.item_name, i.rarity, i.attribute, i.hp, i.atk
     FROM user_items AS ui
     INNER JOIN items AS i ON ui.item_id = i.item_id
     WHERE ui.user_id = :user_id
     ORDER BY i.rarity_rank, i.item_id, ui.id'
);
$stmt->execute([':user_id' => USER_ID]);
$options = $stmt->fetchAll();

pageHeader('チーム編成');
?>
<style>
  .team  { display: flex; gap: 24px; margin: 16px 0 28px; }
  .empty { width: 124px; height: 176px; border: 3px dashed #bbb; border-radius: 8px; box-sizing: border-box;
           display: flex; align-items: center; justify-content: center; color: #999; position: relative; }
  .empty .badge { position: absolute; bottom: -10px; left: 50%; transform: translateX(-50%);
                  background: #999; color: #fff; font-size: 0.7em; border-radius: 10px; padding: 1px 8px; }
  .total { font-size: 1.1em; font-weight: bold; }
  select { padding: 4px; font-size: 0.95em; }
</style>

<?php if ($error !== ''): ?>
  <p class="msg"><?= h($error) ?></p>
<?php endif; ?>
<?php if ($message !== ''): ?>
  <p class="ok"><?= h($message) ?></p>
<?php endif; ?>

<h2>今のチーム</h2>
<div class="team">
  <?php for ($slot = 1; $slot <= TEAM_SIZE; $slot++): ?>
    <?php $label = $slot === 1 ? 'リーダー' : '枠' . $slot; ?>
    <?php if (isset($team[$slot])): ?>
      <?= cardHtml($team[$slot], $label) ?>
    <?php else: ?>
      <div class="empty">空き<div class="badge"><?= h($label) ?></div></div>
    <?php endif; ?>
  <?php endfor; ?>
</div>
<p class="total">チーム合計　HP <?= h($totalHp) ?> ／ ATK <?= h($totalAtk) ?></p>

<h2>チームを編成する</h2>
<?php if (count($options) === 0): ?>
  <p>キャラを持っていません。<a href="gacha.php">ガチャを引く</a></p>
<?php else: ?>
  <form method="post">
    <table>
      <?php for ($slot = 1; $slot <= TEAM_SIZE; $slot++): ?>
      <tr>
        <th><?= $slot === 1 ? 'リーダー（枠1）' : '枠' . $slot ?></th>
        <td>
          <select name="slot[<?= $slot ?>]">
            <option value="0">（空き）</option>
            <?php foreach ($options as $op): ?>
              <?php $selected = isset($team[$slot]) && (int)$team[$slot]['user_item_id'] === (int)$op['id']; ?>
              <option value="<?= h($op['id']) ?>" <?= $selected ? 'selected' : '' ?>>
                [<?= h($op['rarity']) ?>][<?= h($op['attribute']) ?>] <?= h($op['title']) ?> <?= h($op['item_name']) ?>
                （HP <?= h($op['hp']) ?> / ATK <?= h($op['atk']) ?>）ID:<?= h($op['id']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </td>
      </tr>
      <?php endfor; ?>
    </table>
    <button type="submit">チームを保存</button>
  </form>
<?php endif; ?>

<?php pageFooter(); ?>
