-- ==================================================
-- ボックスガチャ（キャラクター版）用 データベース
-- 実行方法（MySQLの中で）：source /root/sql/gacha_db.sql;
-- ※実行すると、ガチャ履歴・所持キャラ・チーム編成も最初の状態に戻ります
-- ==================================================
SET NAMES utf8mb4;

CREATE DATABASE IF NOT EXISTS gacha_game DEFAULT CHARACTER SET utf8mb4;
USE gacha_game;

-- 何度実行しても作り直せるように、先に削除しておく
DROP TABLE IF EXISTS user_teams;
DROP TABLE IF EXISTS user_items;
DROP TABLE IF EXISTS gacha_histories;
DROP TABLE IF EXISTS box_stocks;
DROP TABLE IF EXISTS gacha_items;
DROP TABLE IF EXISTS items;

-- --------------------------------------------------
-- items：キャラクターマスタ
-- rarity      … UR / SSR / SR / R / N
-- rarity_rank … 並び替え用（UR=1 〜 N=5）
-- attribute   … 属性（火・水・風・光・闇）
-- kind        … 見た目の種類（human = 人、monster = モンスター）
-- color       … 髪や体の色
-- --------------------------------------------------
CREATE TABLE items (
  item_id     INT PRIMARY KEY,
  title       VARCHAR(30) NOT NULL,
  item_name   VARCHAR(30) NOT NULL,
  rarity      VARCHAR(3)  NOT NULL,
  rarity_rank INT         NOT NULL,
  attribute   VARCHAR(2)  NOT NULL,
  hp          INT         NOT NULL,
  atk         INT         NOT NULL,
  kind        VARCHAR(10) NOT NULL,
  color       VARCHAR(7)  NOT NULL
);

-- --------------------------------------------------
-- gacha_items：ガチャラインナップ
-- weight：ボックスに最初に入っている数（合計1000）
-- --------------------------------------------------
CREATE TABLE gacha_items (
  gacha_id INT NOT NULL,
  item_id  INT NOT NULL,
  weight   INT NOT NULL,
  PRIMARY KEY (gacha_id, item_id)
);

-- box_stocks：ボックスの残数（プレイヤーごと）
CREATE TABLE box_stocks (
  user_id   INT NOT NULL,
  gacha_id  INT NOT NULL,
  item_id   INT NOT NULL,
  remaining INT NOT NULL,
  PRIMARY KEY (user_id, gacha_id, item_id)
);

-- gacha_histories：ガチャ履歴（history_id で1回分をまとめる）
CREATE TABLE gacha_histories (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  history_id INT NOT NULL,
  user_id    INT NOT NULL,
  gacha_id   INT NOT NULL,
  item_id    INT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- user_items：プレイヤーが持っているキャラ（1行 = 1体）
CREATE TABLE user_items (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  user_id    INT NOT NULL,
  item_id    INT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- user_teams：チーム編成（3枠、枠1がリーダー）
CREATE TABLE user_teams (
  user_id      INT NOT NULL,
  slot         INT NOT NULL,
  user_item_id INT NOT NULL,
  PRIMARY KEY (user_id, slot)
);

-- --------------------------------------------------
-- キャラクターマスタ（18体）
-- --------------------------------------------------
INSERT INTO items (item_id, title, item_name, rarity, rarity_rank, attribute, hp, atk, kind, color) VALUES
-- UR（2体）
( 1, '天翔の覇王',     'レイガ',     'UR',  1, '光', 9800, 9500, 'human',   '#f5d142'),
( 2, '星詠みの魔女',   'セレス',     'UR',  1, '闇', 9200, 9900, 'human',   '#7b5cd6'),
-- SSR（3体）
( 3, '紅蓮の剣士',     'カグラ',     'SSR', 2, '火', 7600, 7900, 'human',   '#d8432f'),
( 4, '蒼雷の槍使い',   'ジン',       'SSR', 2, '水', 7400, 8100, 'human',   '#2f6fd8'),
( 5, '白銀の守護騎士', 'リオ',       'SSR', 2, '光', 8600, 6900, 'human',   '#c9ced6'),
-- SR（4体）
( 6, '疾風の弓使い',   'ミナ',       'SR',  3, '風', 5600, 6200, 'human',   '#3fae5a'),
( 7, '鋼拳の武闘家',   'ゴウ',       'SR',  3, '火', 6400, 5800, 'human',   '#5a3b22'),
( 8, '癒しの僧侶',     'ユイ',       'SR',  3, '光', 6000, 4800, 'human',   '#f2a7c3'),
( 9, '影走りの忍',     'シノ',       'SR',  3, '闇', 5200, 6400, 'human',   '#2b2b38'),
-- R（5体）
(10, '見習い剣士',     'トマ',       'R',   4, '火', 3800, 3600, 'human',   '#b5651d'),
(11, '村の魔法使い',   'ポポ',       'R',   4, '水', 3200, 4000, 'human',   '#6aa8e8'),
(12, '旅の商人',       'ルカ',       'R',   4, '風', 3600, 3200, 'human',   '#9b8b5a'),
(13, '森の狩人',       'ネル',       'R',   4, '風', 3400, 3800, 'human',   '#4f7f3a'),
(14, '新米兵士',       'ダン',       'R',   4, '水', 4000, 3000, 'human',   '#3c3c3c'),
-- N（4体）
(15, 'ぷるぷる',       'スライム',   'N',   5, '水', 1500, 1200, 'monster', '#5ab4ef'),
(16, '夜を飛ぶ',       'コウモリ',   'N',   5, '闇', 1200, 1500, 'monster', '#6b4f8c'),
(17, 'いたずら好き',   'ゴブリン',   'N',   5, '風', 1600, 1400, 'monster', '#6fae3f'),
(18, '森の',           'おばけキノコ','N',  5, '火', 1800, 1000, 'monster', '#d9534f');

-- --------------------------------------------------
-- ガチャラインナップ（レアリティごとの合計は前と同じ 10 / 90 / 200 / 300 / 400）
-- --------------------------------------------------
INSERT INTO gacha_items (gacha_id, item_id, weight) VALUES
(1,  1,   5), (1,  2,   5),                                         -- UR  合計 10
(1,  3,  30), (1,  4,  30), (1,  5,  30),                           -- SSR 合計 90
(1,  6,  50), (1,  7,  50), (1,  8,  50), (1,  9,  50),             -- SR  合計 200
(1, 10,  60), (1, 11,  60), (1, 12,  60), (1, 13,  60), (1, 14, 60), -- R   合計 300
(1, 15, 100), (1, 16, 100), (1, 17, 100), (1, 18, 100);             -- N   合計 400
