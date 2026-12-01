CREATE TABLE IF NOT EXISTS card_sets (
  id INT NOT NULL AUTO_INCREMENT,
  name VARCHAR(255) NOT NULL,
  description TEXT NOT NULL DEFAULT (''),
  watermark VARCHAR(20) NOT NULL,
  weight INT NOT NULL DEFAULT 0,
  base_deck BOOLEAN NOT NULL DEFAULT FALSE,
  active BOOLEAN NOT NULL DEFAULT TRUE,
  PRIMARY KEY (id),
  UNIQUE KEY card_sets_name_watermark (name, watermark)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

ALTER TABLE card_sets MODIFY COLUMN watermark VARCHAR(20) NOT NULL;

CREATE TABLE IF NOT EXISTS black_cards (
  id INT NOT NULL AUTO_INCREMENT,
  card_set_id INT NOT NULL,
  text TEXT NOT NULL,
  pick INT NOT NULL DEFAULT 1,
  draw INT NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  KEY black_cards_set_idx (card_set_id),
  CONSTRAINT black_cards_set_fk FOREIGN KEY (card_set_id)
    REFERENCES card_sets (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS white_cards (
  id INT NOT NULL AUTO_INCREMENT,
  card_set_id INT NOT NULL,
  text TEXT NOT NULL,
  PRIMARY KEY (id),
  KEY white_cards_set_idx (card_set_id),
  CONSTRAINT white_cards_set_fk FOREIGN KEY (card_set_id)
    REFERENCES card_sets (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
