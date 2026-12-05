-- 202 · TuRenta: idioma por USUARIO (español, inglés, francés, portugués, italiano). Se puede correr muchas veces.
-- Vacío = el que elija con el botón 🌐 (cookie) o español. El idioma de las páginas del cliente final sigue siendo
-- negocios.idioma_publico (migración 200); los documentos del SRI y textos legales siguen en español.
ALTER TABLE usuarios ADD COLUMN IF NOT EXISTS idioma VARCHAR(2);
DO $$ BEGIN
    ALTER TABLE usuarios ADD CONSTRAINT usuarios_idioma_check CHECK (idioma IS NULL OR idioma IN ('es','en','fr','pt','it'));
EXCEPTION WHEN duplicate_object THEN NULL; END $$;
