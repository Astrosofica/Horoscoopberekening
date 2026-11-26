-- Wiel-identiteit: één record per kaart, zodat het beeld altijd bij de
-- kaart hoort die op de pagina staat (token in de beeld-URL).
-- Uitvoeren op de omgeving die nog geen wheel_charts-tabel heeft.

CREATE TABLE IF NOT EXISTS wheel_charts (
    token CHAR(32) NOT NULL,
    chart_hash CHAR(64) NOT NULL,
    payload MEDIUMTEXT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (token),
    UNIQUE KEY idx_wheel_charts_hash (chart_hash),
    KEY idx_wheel_charts_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
