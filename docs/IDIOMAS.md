# Idiomas de TuRenta (Tukán Idiomas v2): español, inglés, francés, portugués e italiano

El idioma es **por usuario** y se guarda en su perfil (`usuarios.idioma`, migración 202). Lo elige con el botón 🌐 (menú lateral, «Más», pantalla de entrar y páginas públicas) o en **Mi cuenta → Idioma**.
La prioridad es: `?lang=` › cookie › idioma del perfil › español. Al entrar con la sesión de otro aparato el perfil manda sobre la cookie.

## Cómo funciona
- `src/tukan_idiomas.php`: copia SIN CAMBIOS de `tukan-central/compartido/tukan_idiomas.php` (v2, md5 a43f3fc527be3d3819dc5e4e36580d6b).
- La página se arma en español y se traduce al final (`idioma_iniciar()` en `vista()`, `vista_admin()` y `vista_publica()` de `app/bootstrap.php`) con `idiomas/xx.php`.
- `vista_publica_en()` (reserva y portal para negocios de EE.UU.: `negocios.idioma_publico = 'en'`) sigue siendo inglés escrito a mano y no pasa por el traductor.
- Fechas y dinero por idioma: `fecha_corta()`, `fecha_larga()` y `dinero()` (meses y días en el idioma; `$1,234.50` en inglés).
- Mensajes de WhatsApp al cliente: `WhatsApp::enlace()` traduce al idioma del cliente (`idioma_publico`: es o en).
- JavaScript: `TR('texto')`; los textos están en `idiomas/js.txt` y `idioma_js()` los publica en cada diseño.
- Textos del SRI y textos legales de Ecuador quedan en español. Lo que escribe el usuario (nombres, notas, productos) no se traduce.

## Estado (5 dic 2026)
| Idioma | Frases traducidas |
|---|---|
| Inglés | 1526 (las pantallas del sistema recorridas con un recorrido real; faltan las menos usadas, ver abajo) |
| Francés | 509 (de la memoria de traducción) |
| Portugués | 475 (de la memoria de traducción) |
| Italiano | 498 (de la memoria de traducción) |

`idiomas/claves.txt` lista todo lo que se encontró escrito en español en el programa (incluye algo de ruido: fragmentos de HTML).

## Agregar textos nuevos
1. Escribir el texto en español en la vista (no hace falta nada más para que se vea en español).
2. Con `TURENTA_IDIOMA_FALTANTES=/tmp/faltan.txt php -S 127.0.0.1:8080 tests/router.php` y `?lang=en`, recorrer las pantallas: queda anotado lo que no tiene traducción (los números se escriben `{n}`, el texto variable `{s}`).
3. Agregarlo a `idiomas/claves.txt` y su traducción a `idiomas/en.json` (y `fr.json`, `pt.json`, `it.json`).
4. `php bin/idiomas.php` arma `idiomas/xx.php` y revisa que `{n}`/`{s}` coincidan. Pruebas: `php tests/run_tests.php logica_202_idiomas`.

## Servidor
La migración `202_idioma.sql` debe correr ANTES de abrir el código nuevo; `deploy/instalar.sh` ya la aplica (paso 3b).
