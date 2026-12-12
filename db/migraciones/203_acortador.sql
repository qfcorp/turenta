-- 203 · Achicar enlaces (12 dic 2026): las 2 tablas de la pieza compartida src/tukan_acortador.php (historial y ajustes por negocio).
--   La pieza las crea sola si faltan; aquí van con las migraciones numeradas (mismo SQL que tukan_acortador_crear_tablas).
CREATE TABLE IF NOT EXISTS tukan_acortador_enlaces (id BIGSERIAL PRIMARY KEY, cliente_ref VARCHAR(60) NOT NULL, usuario_ref VARCHAR(60),
    url_larga TEXT NOT NULL, palabra VARCHAR(100) NOT NULL, dominio VARCHAR(60) NOT NULL, origen VARCHAR(20) NOT NULL, creado TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE IF NOT EXISTS tukan_acortador_ajustes (cliente_ref VARCHAR(60) NOT NULL, clave VARCHAR(30) NOT NULL,
    valor VARCHAR(100) NOT NULL, PRIMARY KEY (cliente_ref, clave));
CREATE INDEX IF NOT EXISTS tukan_acortador_enlaces_cli ON tukan_acortador_enlaces (cliente_ref, id);
