-- Idioma por usuario (Tukán Idiomas v2): es, en, fr, pt, it. NULL = el del navegador / español.
ALTER TABLE usuarios ADD COLUMN IF NOT EXISTS idioma varchar(2);
