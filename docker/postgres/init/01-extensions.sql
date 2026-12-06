-- Roda só na primeira criação do volume pgdata.
CREATE EXTENSION IF NOT EXISTS unaccent;
CREATE EXTENSION IF NOT EXISTS pgcrypto;

-- unaccent() é STABLE; colunas geradas e índices exigem IMMUTABLE.
CREATE OR REPLACE FUNCTION public.normalizar_texto(texto text)
RETURNS text
LANGUAGE sql IMMUTABLE PARALLEL SAFE STRICT
AS $$
    SELECT upper(regexp_replace(trim(public.unaccent('public.unaccent'::regdictionary, texto)), '\s+', ' ', 'g'))
$$;

CREATE SCHEMA IF NOT EXISTS dw;
