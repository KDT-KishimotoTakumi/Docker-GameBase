<?php
// ==================================================
// データベース接続と共通の関数
// ==================================================

// ログイン機能はまだないので、ユーザーID 1 として動かす
const USER_ID = 1;

// 今回使うガチャのID
const GACHA_ID = 1;

// チームの枠の数
const TEAM_SIZE = 3;

// MySQLに接続する（ホスト名は docker-compose.yml のサービス名「mysql」）
function getDb(): PDO
{
    $dsn = 'mysql:host=mysql;dbname=gacha_game;charset=utf8mb4';
    return new PDO($dsn, 'root', 'p@ssword', [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
}

// HTMLに表示する文字をエスケープする（XSS対策）
function h($str): string
{
    return htmlspecialchars((string)$str, ENT_QUOTES, 'UTF-8');
}

// ページの上の部分（メニュー付き）
function pageHeader(string $title): void
{
    $title = h($title);
    echo <<<HTML
<!DOCTYPE html>
<html lang="ja">
<head>
<meta charset="UTF-8">
<title>{$title}</title>
<style>
  body   { font-family: sans-serif; margin: 20px; }
  nav a  { margin-right: 16px; }
  table  { border-collapse: collapse; margin: 12px 0; }
  th, td { border: 1px solid #ddd; padding: 6px 12px; text-align: left; }
  th     { background: #f2f2f2; }
  .msg   { color: #c00; }
  .ok    { color: green; font-weight: bold; }
  button { padding: 8px 18px; margin-right: 8px; font-size: 1em; cursor: pointer; }

  /* ---------- キャラクターカード ---------- */
  .cards  { display: grid; grid-template-columns: repeat(5, 124px); gap: 14px; margin: 16px 0; }
  .ccard  { width: 124px; height: 176px; border-radius: 8px; border: 3px solid; box-sizing: border-box;
            display: flex; flex-direction: column; align-items: center; padding: 4px; position: relative; }
  .ccard svg { width: 76px; height: 76px; border-radius: 6px; margin-top: 18px; }
  .ccard .rank  { position: absolute; top: 2px; left: 6px; font-weight: bold; font-size: 0.95em; }
  .ccard .attr  { position: absolute; top: 3px; right: 6px; font-size: 0.75em; font-weight: bold;
                  background: rgba(255,255,255,0.75); border-radius: 4px; padding: 0 4px; color: #333; }
  .ccard .ctitle { font-size: 0.65em; margin-top: 4px; white-space: nowrap; }
  .ccard .cname  { font-size: 0.85em; font-weight: bold; white-space: nowrap; }
  .ccard .cstat  { font-size: 0.65em; margin-top: 2px; white-space: nowrap; }
  .ccard .badge  { position: absolute; bottom: -10px; left: 50%; transform: translateX(-50%);
                   background: #c00; color: #fff; font-size: 0.7em; border-radius: 10px; padding: 1px 8px; white-space: nowrap; }

  /* レアリティごとの色 */
  .r-UR  { background: linear-gradient(135deg, #fff4b0, #f2c200); border-color: #c99a00; color: #6b4b00;
           box-shadow: 0 0 18px 4px rgba(255, 200, 0, 0.9); }
  .r-SSR { background: linear-gradient(135deg, #f3d9ff, #b85ee6); border-color: #8a2fbf; color: #4a0f6b;
           box-shadow: 0 0 12px 2px rgba(180, 80, 230, 0.7); }
  .r-SR  { background: #dcecff; border-color: #3b7dd8; color: #123d78; }
  .r-R   { background: #eeeeee; border-color: #999;    color: #444; }
  .r-N   { background: #cfc8bd; border-color: #7a7266; color: #4a443b; }

  .rtext-UR  { color: #c99a00; font-weight: bold; }
  .rtext-SSR { color: #8a2fbf; font-weight: bold; }
  .rtext-SR  { color: #3b7dd8; font-weight: bold; }
</style>
</head>
<body>
<nav>
  <a href="gacha.php">ボックスガチャ</a>
  <a href="my_items.php">所持キャラ</a>
  <a href="team.php">チーム編成</a>
  <a href="stats.php">結果集計</a>
</nav>
<h1>{$title}</h1>
HTML;
}

// ページの下の部分
function pageFooter(): void
{
    echo "</body>\n</html>\n";
}

// レアリティを色付きの文字で表示する
function rarityLabel(string $rarity): string
{
    return '<span class="rtext-' . h($rarity) . '">' . h($rarity) . '</span>';
}

// --------------------------------------------------
// キャラクターの絵をSVGで描く（すべてオリジナル）
// 属性で背景色、color で髪（モンスターは体）の色を変える
// --------------------------------------------------
function avatarSvg(array $c): string
{
    $bg = [
        '火' => '#ffd9cc', '水' => '#d4e8ff', '風' => '#d8f5d0', '光' => '#fff6c7', '闇' => '#e2d6f2',
    ][$c['attribute']] ?? '#eeeeee';
    $color = h($c['color']);

    $svg = '<svg viewBox="0 0 100 100" xmlns="http://www.w3.org/2000/svg">';
    $svg .= '<rect width="100" height="100" fill="' . $bg . '"/>';

    if ($c['kind'] === 'monster') {
        // モンスター：丸い体に大きな目
        $svg .= '<ellipse cx="50" cy="62" rx="34" ry="28" fill="' . $color . '"/>';
        $svg .= '<ellipse cx="38" cy="58" rx="8" ry="10" fill="#fff"/><ellipse cx="62" cy="58" rx="8" ry="10" fill="#fff"/>';
        $svg .= '<circle cx="39" cy="60" r="4" fill="#222"/><circle cx="61" cy="60" r="4" fill="#222"/>';
        $svg .= '<path d="M42 74 Q50 80 58 74" stroke="#222" stroke-width="2.5" fill="none"/>';
    } else {
        // 人：体・顔・髪・目・口
        $svg .= '<path d="M18 100 Q50 66 82 100 Z" fill="' . $color . '" opacity="0.85"/>';
        $svg .= '<circle cx="50" cy="50" r="24" fill="#ffe0c4"/>';
        $svg .= '<path d="M25 48 Q26 20 50 20 Q74 20 75 48 Q66 34 50 34 Q34 34 25 48 Z" fill="' . $color . '"/>';
        $svg .= '<circle cx="41" cy="52" r="3.2" fill="#222"/><circle cx="59" cy="52" r="3.2" fill="#222"/>';
        $svg .= '<path d="M44 62 Q50 66 56 62" stroke="#a5523a" stroke-width="2" fill="none"/>';
    }

    // レアリティごとのアクセサリー
    if ($c['rarity'] === 'UR') {
        $svg .= '<path d="M34 22 L38 8 L44 16 L50 4 L56 16 L62 8 L66 22 Z" fill="#ffcc00" stroke="#b38f00" stroke-width="1.5"/>';
    } elseif ($c['rarity'] === 'SSR') {
        $svg .= '<polygon points="50,10 53,17 61,17 55,22 57,30 50,25 43,30 45,22 39,17 47,17" fill="#ffffff" stroke="#8a2fbf" stroke-width="1.5"/>';
    }

    return $svg . '</svg>';
}

// --------------------------------------------------
// キャラクターカード1枚分のHTML
// $c には items の列（title, item_name, rarity, attribute, hp, atk, kind, color）が必要
// $badge を指定すると、カードの下にラベル（例：リーダー）を表示する
// --------------------------------------------------
function cardInner(array $c): string
{
    return '<div class="rank">' . h($c['rarity']) . '</div>'
         . '<div class="attr">' . h($c['attribute']) . '</div>'
         . avatarSvg($c)
         . '<div class="ctitle">' . h($c['title']) . '</div>'
         . '<div class="cname">' . h($c['item_name']) . '</div>'
         . '<div class="cstat">HP ' . h($c['hp']) . ' / ATK ' . h($c['atk']) . '</div>';
}

function cardHtml(array $c, string $badge = ''): string
{
    $html = '<div class="ccard r-' . h($c['rarity']) . '">' . cardInner($c);
    if ($badge !== '') {
        $html .= '<div class="badge">' . h($badge) . '</div>';
    }
    return $html . '</div>';
}
