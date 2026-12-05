"""Avisos de Tukán en TuRenta con un navegador de verdad (Playwright/Chromium). Lo llama tests/prueba_web_avisos.sh, que deja corriendo
el Panel Tukán Central de prueba y TuRenta. Variables: BASE, DB, N1 (negocio 1, plan Quinta), N2 (negocio 2, plan Básico), AVISOS_DIR, SALIDA,
CENTRAL_DB, CENTRAL_PID. Sale con código 1 si algo falla o si el navegador ve errores de JavaScript."""
import hashlib, json, os, signal, sqlite3, subprocess, sys, time
from playwright.sync_api import sync_playwright

BASE, DB, N1, N2 = os.environ['BASE'], os.environ['DB'], os.environ['N1'], os.environ['N2']
AVISOS_DIR, SALIDA, CENTRAL_DB, CENTRAL_PID = os.environ['AVISOS_DIR'], os.environ['SALIDA'], os.environ['CENTRAL_DB'], int(os.environ['CENTRAL_PID'])
ENV = dict(os.environ, PGPASSWORD=os.environ.get('PGPASSWORD', 'prueba'))
CLAVE = 'claveSegura1'
URGENTE, PROMO, NOVEDAD, RECORDATORIO = 'Urgente: mantenimiento esta noche', f'Promo solo para el cliente {N1}', 'Nuevo: **facturas** al exterior', 'Recuerda renovar tu plan'
ok, fallas, errores = 0, [], []


def check(nombre, esperado, real):
    global ok
    if esperado == real:
        ok += 1
        print(f'  OK    {nombre}')
    else:
        fallas.append(nombre)
        print(f'  FALLA {nombre} — esperado {esperado!r}, salió {real!r}')


def sql(q):
    return subprocess.run(['psql', '-h', '127.0.0.1', '-U', 'turenta', '-d', DB, '-tAc', q], env=ENV, capture_output=True, text=True).stdout.strip()


def otro_dia(negocio, email):
    """Simula que pasó un día: la ventana de hoy ya no cuenta (el programa guarda el día en el archivo de ese administrador)."""
    uid = sql(f"SELECT id FROM usuarios WHERE email = '{email}'")
    f = os.path.join(AVISOS_DIR, 'admin_' + hashlib.sha256(f'{negocio}|{uid}'.encode()).hexdigest()[:24] + '.json')
    d = json.load(open(f))
    d['dia'] = '2000-01-01'
    json.dump(d, open(f, 'w'))


def nueva(nav, ancho=1100, **kw):
    ctx = nav.new_context(viewport={'width': ancho, 'height': 800}, locale='es-EC', **kw)
    ctx.route('https://tukansoftware.com/**', lambda r: r.fulfill(status=200, content_type='text/html', body='<p>destino de prueba</p>'))
    pg = ctx.new_page()
    pg.on('console', lambda m: errores.append(f'{pg.url}: {m.text}') if m.type == 'error' else None)
    pg.on('pageerror', lambda e: errores.append(f'{pg.url}: {e}'))
    return ctx, pg


def entrar(pg, email, clave=CLAVE, ruta='login'):
    pg.goto(f'{BASE}/?r={ruta}')
    pg.fill('#email', email)
    pg.fill('#clave', clave)
    pg.click('button[type=submit]')
    pg.wait_for_load_state('networkidle')


def sin_avisos(pg):
    pg.wait_for_timeout(900)
    return [pg.locator('#tkav-raiz').count(), pg.locator('.tkav-campana').count(), pg.locator('.tkav-modal').count()]


def lista_a_mano(pg):
    return pg.request.get(f'{BASE}/?tukan_avisos=lista', headers={'X-Tukan-Avisos': '1'}).json()


os.makedirs(SALIDA, exist_ok=True)
with sync_playwright() as p:
    nav = p.chromium.launch()

    print('== La dueña del negocio 1 (plan Quinta)')
    ctx, pg = nueva(nav)
    entrar(pg, 'dueno1@prueba.ec')
    pg.wait_for_selector('.tkav-modal', timeout=8000)
    check('Al entrar sale UNA ventana: la urgente', URGENTE, pg.inner_text('.tkav-modal h2'))
    check('La urgente no tiene ✕ ni «No mostrar más», solo «Entendido»', [0, 0, 'Entendido'], [pg.locator('.tkav-x').count(), pg.locator('.tkav-sec').count(), pg.locator('.tkav-pie button').first.inner_text()])
    check('El texto con **negrita** se dibuja con <b>', 'no habrá servicio', pg.locator('.tkav-modal .tkav-texto b').inner_text())
    check('La campanita está arriba a la derecha de la pantalla (una sola vez)', True, pg.locator('main .tkav-campana').count() == 1 and pg.locator('.tkav-campana').count() == 1)
    pg.keyboard.press('Escape')
    pg.mouse.click(5, 5)
    pg.wait_for_timeout(300)
    check('Escape y clic afuera NO cierran la urgente', 1, pg.locator('.tkav-modal').count())
    pg.screenshot(path=os.path.join(SALIDA, 'turenta_ventana_urgente.png'))
    pg.reload()
    pg.wait_for_selector('.tkav-modal', timeout=8000)
    check('Si recarga sin leerla, la urgente vuelve a salir', URGENTE, pg.inner_text('.tkav-modal h2'))
    pg.click('.tkav-pie button')
    pg.wait_for_timeout(300)
    check('«Entendido» la cierra', 0, pg.locator('.tkav-modal').count())
    pg.goto(f'{BASE}/?r=calendario')
    pg.wait_for_selector('#tkav-raiz:not([hidden])', timeout=8000)
    pg.wait_for_timeout(500)
    check('Cambiar de pantalla el mismo día: ninguna otra ventana (una por día)', 0, pg.locator('.tkav-modal').count())
    check('El recordatorio sale como franja arriba, sin molestar', [True, True], [RECORDATORIO in pg.inner_text('.tkav-franja'), pg.evaluate("document.body.firstElementChild.classList.contains('tkav-franja')")])
    check('La franja trae su botón con el enlace del programa', '/?r=mi_plan', pg.locator('.tkav-franja a').get_attribute('href'))
    check('La campanita cuenta los avisos sin leer (3: la urgente ya se leyó)', '3', pg.inner_text('.tkav-n'))
    pg.screenshot(path=os.path.join(SALIDA, 'turenta_franja_y_campana.png'))
    pg.click('.tkav-campana')
    titulos = pg.locator('.tkav-item .tkav-it b').all_inner_texts()
    check('La lista de la campanita trae los 4 avisos que le tocan', sorted([URGENTE, PROMO, NOVEDAD, RECORDATORIO]), sorted(titulos))
    check('El aviso de OTRO cliente no sale', False, 'Aviso de otro cliente' in titulos)
    pg.screenshot(path=os.path.join(SALIDA, 'turenta_campana_abierta.png'))
    pg.keyboard.press('Escape')
    check('Los textos de la pantalla están en español', ['Avisos'], [pg.get_attribute('.tkav-campana', 'aria-label').split(' (')[0]])
    # El idioma: los textos se traducen con tukan_tr
    pg.goto(f'{BASE}/?r=inicio&lang=en')
    pg.wait_for_selector('#tkav-raiz:not([hidden])', timeout=8000)
    check('En inglés la campanita ya no se llama «Avisos» (tukan_tr)', True, pg.get_attribute('.tkav-campana', 'aria-label').split(' (')[0] != 'Avisos')
    pg.click('.tkav-campana')
    check('…y «Marcar todo como leído» sale «Mark all as read»', True, pg.locator('.tkav-link', has_text='Mark all as read').count() == 1)
    pg.goto(f'{BASE}/?r=inicio&lang=es')

    print('-- Otros días (una ventana por día)')
    visto = []
    for dia in range(1, 5):
        otro_dia(N1, 'dueno1@prueba.ec')
        pg.reload()
        pg.wait_for_timeout(1200)
        if pg.locator('.tkav-modal').count():
            visto.append(pg.inner_text('.tkav-modal h2'))
            if visto[-1] == PROMO:
                check('Ventana normal: trae «Entendido» y «No mostrar más»', True, pg.locator('.tkav-sec').count() == 1)
                pg.click('.tkav-sec')
            else:
                with ctx.expect_page() as nueva_pag:
                    pg.click('.tkav-modal a.tkav-boton')
                nueva_pag.value.close()
                pg.click('.tkav-pie button')
            pg.wait_for_timeout(300)
        check(f'Día {dia + 1}: como máximo una ventana', True, pg.locator('.tkav-modal').count() <= 1)
    check('Salieron una por día, de la más nueva a la más vieja: la promo del cliente y la novedad (la del otro cliente nunca)', [PROMO, NOVEDAD], visto)

    print('== El otro administrador del mismo negocio (rol «admin», mismo nivel que el dueño)')
    ctx2, pa = nueva(nav)
    entrar(pa, 'admin@prueba.ec')
    pa.wait_for_selector('.tkav-modal', timeout=8000)
    check('El administrador lleva su propia cuenta: a él también le sale la urgente', URGENTE, pa.inner_text('.tkav-modal h2'))
    pa.click('.tkav-pie button')

    print('== Vendedor, consulta, coordinador, sin sesión, cuenta de ejemplo de Google y app de Google Play')
    for rol, etiqueta in [('vendedor', 'El vendedor'), ('consulta', 'El usuario de solo consulta'), ('coordinador', 'El coordinador')]:
        cx, pr = nueva(nav)
        entrar(pr, f'{rol}@prueba.ec')
        check(f'{etiqueta} no ve campanita ni ventana ni nada', [0, 0, 0], sin_avisos(pr))
        r = lista_a_mano(pr)
        check(f'…y si {etiqueta.lower()} pide la lista a mano le contestan vacío', [True, False, [], None], [r['ok'], r['activo'], r['items'], r['ventana']])
        cx.close()
    ctx4, ps = nueva(nav)
    ps.goto(f'{BASE}/?r=login')
    check('Sin sesión (pantalla de entrar) no hay nada de avisos', [0, 0, 0], sin_avisos(ps))
    r = lista_a_mano(ps)
    check('…ni por la consulta', [False, []], [r['activo'], r['items']])
    ctx5, pe = nueva(nav)
    entrar(pe, 'revisor.google@tukanec.com')
    check('La cuenta de ejemplo del revisor de Google (no es cliente de Tukán) no ve nada', [0, 0, 0], sin_avisos(pe))
    ctx6, pi = nueva(nav)
    ctx6.add_cookies([{'name': 'te_app', 'value': 'play', 'url': BASE}])
    entrar(pi, 'dueno2@prueba.ec')
    check('En la app de Google Play tampoco: nada de promociones', [0, 0, 0], sin_avisos(pi))

    print('== El negocio 2 (plan Básico: lista de módulos corta, aun así trae Avisos de Tukán)')
    ctx7, pb = nueva(nav)
    entrar(pb, 'dueno2@prueba.ec')
    pb.wait_for_selector('.tkav-modal', timeout=8000)
    check('El negocio 2 también recibe la urgente (es para todo el programa)', URGENTE, pb.inner_text('.tkav-modal h2'))
    pb.click('.tkav-pie button')
    pb.click('.tkav-campana')
    tb = pb.locator('.tkav-item .tkav-it b').all_inner_texts()
    check('La promo del cliente 1 y el aviso del cliente 999 NO le salen al negocio 2', sorted([URGENTE, NOVEDAD, RECORDATORIO]), sorted(tb))

    print('== Avisos de Tukán no se ofrece a la venta (Mi plan, pedir demo)')
    pb.goto(f'{BASE}/?r=planes')
    check('Mi plan no lista «Avisos de Tukán» como módulo para elegir o pedir', 0, pb.locator('.mp-mod', has_text='Avisos de Tukán').count())
    check('…pero el módulo «Avisos por Telegram» de siempre sí sigue', 1, pb.locator('.mp-mod', has_text='Avisos por Telegram').count())
    import re
    check('Mi plan no cuenta Avisos de Tukán entre los módulos (el negocio 2 en Básico: 0 de 17, los que se venden)', True, re.search(r'(^|\s)0 de 17 módulos', pb.inner_text('main')) is not None)
    ctx_r, pr2 = nueva(nav)
    pr2.goto(f'{BASE}/?r=registro')
    check('El pedido de demo no lista «Avisos de Tukán»', [0, True], [pr2.locator('.mod-elegir-item', has_text='Avisos de Tukán').count(), pr2.locator('.mod-elegir-item', has_text='Avisos por Telegram').count() == 1])

    print('== El súper usuario de Tukán mirando un negocio no ve ni lee los avisos del cliente')
    ctx8, psu = nueva(nav)
    entrar(psu, 'super@tukan.prueba', 'SuperClave2026', 'admin_entrar')
    psu.goto(f'{BASE}/?r=admin_negocio&id={N1}')
    check('El panel del súper trae «Avisos de Tukán» entre los módulos del negocio (para apagarlo)', True, psu.locator('.adm-mod-item', has_text='Avisos de Tukán').count() == 1)
    psu.click('form[action*="admin_ver"] button')
    psu.wait_for_load_state('networkidle')
    check('El súper usuario está dentro del negocio (franja «Estás viendo…»)', 1, psu.locator('.franja-admin').count())
    check('…y no ve campanita ni ventana (no lee los avisos por el dueño)', [0, 0, 0], sin_avisos(psu))

    print('== El módulo «avisos_tukan» apagado para el negocio 1')
    sql(f"UPDATE negocios SET modulos_quitados = 'avisos_tukan' WHERE id = {N1}")
    pg.reload()
    check('Con el módulo apagado la dueña no ve campanita ni ventana', [0, 0, 0], sin_avisos(pg))
    r = lista_a_mano(pg)
    check('…y la consulta a mano contesta vacío', [False, []], [r['activo'], r['items']])
    sql(f"UPDATE negocios SET modulos_quitados = '' WHERE id = {N1}")
    pg.reload()
    pg.wait_for_selector('#tkav-raiz:not([hidden])', timeout=8000)
    check('Vuelve a encenderlo y la campanita regresa', 1, pg.locator('.tkav-campana').count())
    check('Apagarlo no borró lo que ya había leído (la urgente sigue leída: sin ventana)', 0, pg.locator('.tkav-modal').count())

    print('== Celular (390 px)')
    ctx9, pm = nueva(nav, 390, is_mobile=True, has_touch=True)
    entrar(pm, 'dueno2@prueba.ec')
    otro_dia(N2, 'dueno2@prueba.ec')
    pm.reload()
    pm.wait_for_selector('.tkav-modal', timeout=8000)
    caja = pm.locator('.tkav-modal').bounding_box()
    check('La ventana cabe en el celular', True, caja['x'] >= 0 and caja['x'] + caja['width'] <= 390 and pm.evaluate('document.documentElement.scrollWidth') <= 390)
    pm.screenshot(path=os.path.join(SALIDA, 'turenta_ventana_390.png'))
    pm.click('.tkav-pie button')
    cb = pm.locator('.tkav-campana').bounding_box()
    check('La campanita se ve en el celular (no queda escondida en el menú)', True, cb is not None and 0 <= cb['x'] and cb['x'] + cb['width'] <= 390 and cb['y'] >= 0)
    pm.click('.tkav-campana')
    caja = pm.locator('.tkav-panel').bounding_box()
    check('La lista de la campanita cabe en el celular', True, caja['x'] >= 0 and caja['x'] + caja['width'] <= 390)
    pm.screenshot(path=os.path.join(SALIDA, 'turenta_campana_390.png'))

    print('== Lo que llega al Panel Tukán Central (estadística)')
    pg.goto(f'{BASE}/?r=inicio')
    pg.wait_for_timeout(800)
    pb.goto(f'{BASE}/?r=inicio'); pb.wait_for_timeout(800)
    con = sqlite3.connect(CENTRAL_DB)
    filas = con.execute('SELECT count(*) FROM avisos_entregas').fetchone()[0]
    check('El Panel recibió las entregas de los administradores (hay filas en avisos_entregas)', True, filas >= 3)

    print('== El Panel Tukán Central caído: TuRenta sigue normal')
    os.kill(CENTRAL_PID, signal.SIGTERM)
    time.sleep(0.5)
    for f in os.listdir(AVISOS_DIR):
        if f.startswith('copia_') or f == 'panel.json':
            os.remove(os.path.join(AVISOS_DIR, f))   # sin copia guardada: peor caso
    ctx10, pk = nueva(nav)
    entrar(pk, 'admin@prueba.ec')
    check('La página abre normal (Inicio) aunque el Panel no conteste', True, pk.locator('main.principal').count() == 1)
    pk.wait_for_timeout(1500)
    check('No sale ninguna ventana ni error en pantalla', 0, pk.locator('.tkav-modal').count())
    pk.goto(f'{BASE}/?r=calendario')
    check('Y las demás pantallas siguen funcionando', True, pk.locator('main.principal').count() == 1)
    nav.close()

check('Sin errores de JavaScript ni de la política de seguridad en el navegador', [], [e for e in errores if 'Failed to load resource' not in e])
print(f'\n{"FALLARON " + str(len(fallas)) + ": " + " | ".join(fallas) if fallas else "TODO BIEN: " + str(ok) + " pruebas"}')
sys.exit(1 if fallas else 0)
