class IngeriarUtilidades {
    // Lo que dura pasar de una página a otra (deslizar), en milisegundos.
    static DESLIZAR = 200;

    // Listas que se recuerdan al salir de su pantalla, para enseñarlas al volver (abrirPantalla). Solo en la
    // memoria de la página: al cerrarla o al salir de la sesión no queda nada.
    static CON_MEMORIA = new RegExp("^api/(superapi\\.php\\?ruta=(dashboard|tabla&tabla=(eventos|educandos|usuarios))"
        + "|reuniones\\.php\\?accion=(calendario|mis_tareas|puntos&buscar=|actas&buscar=)"
        + "|(galeria|facturas)\\.php\\?accion=listar|inventario\\.php\\?accion=datos)$");

    constructor() {
        this.memoria = new Map();
        // Cuántas veces se ha guardado algo, y qué pantalla es la última que se ha abierto.
        this.cambios = 0;
        this.turno = 0;
        this.apertura = null;
    }

    // ¿Tiene el usuario actual este permiso? (E-13). Solo sirve para mostrar u ocultar
    // botones: el servidor vuelve a comprobarlo siempre.
    tienePermiso(codigo) {
        return typeof usuarioActual !== "undefined" &&
            Boolean(usuarioActual?.permisos?.includes(codigo));
    }

    // Permisos por tabla y operación (E-13). Reflejo de PERMISOS_TABLAS de superapi.php, solo
    // para decidir qué botones se muestran: el servidor comprueba siempre. Lo usan la tabla y,
    // desde E-39, el formulario (botón de borrar).
    permisosTabla(tabla, operacion) {
        const mapa = {
            usuarios: {escritura: ["usuarios.gestionar"]},
            usuarios_educandos: {escritura: ["usuarios.gestionar"]},
            educandos: {escritura: ["educandos.gestionar"]},
            eventos: {escritura: ["eventos.gestionar"]},
            educandos_asistencias: {escritura: ["asistencia.gestionar"]},
            // Las facturas se gestionan en su propia vista (E-05): aquí solo lectura.
            facturas: {escritura: []},
            registro_accesos: {escritura: []}
        };
        const definicion = mapa[tabla];
        if (!definicion) {
            return ["configuracion.gestionar"];
        }
        return definicion[operacion] || definicion.escritura;
    }

    // ¿Tiene el usuario alguno de los permisos de esa tabla para esa operación?
    puedeEnTabla(tabla, operacion) {
        return this.permisosTabla(tabla, operacion).some((permiso) => this.tienePermiso(permiso));
    }

    // ---------- Miniaturas en segundo plano ----------
    // Galería, facturas y circulares usan un grupo fijo de Web Workers (hilos aparte) que se
    // crean una vez y se reutilizan: varias miniaturas se generan a la vez sin parar la
    // página. Solo entran en la cola las que están en pantalla o a punto de entrar
    // (IntersectionObserver), así primero se ve lo que se está mirando. Al cambiar de
    // vista se vacía la cola y se libera la memoria de las miniaturas anteriores.

    // Tantos trabajadores como núcleos, entre 2 y 4.
    iniciarTrabajadores() {
        if (this.trabajadores) {
            return;
        }
        this.colaMiniaturas ??= [];
        this.tareasEnCurso = new Map();
        this.siguienteTarea = 1;
        const cantidad = Math.max(2, Math.min(4, navigator.hardwareConcurrency || 2));
        this.trabajadores = Array.from({length: cantidad}, () => {
            const trabajador = new Worker("nucleo/documento-preview-worker.js");
            trabajador.tarea = null;
            trabajador.onmessage = (evento) => this.terminarTarea(trabajador, evento.data);
            trabajador.onerror = (evento) => {
                evento.preventDefault();
                this.terminarTarea(trabajador, {id: trabajador.tarea, kind: "error"});
            };
            return trabajador;
        });
    }

    vaciarColaMiniaturas() {
        this.colaMiniaturas = [];
        this.observadorMiniaturas?.disconnect();
        (this.urlsMiniaturas || []).forEach((url) => URL.revokeObjectURL(url));
        this.urlsMiniaturas = [];
    }

    // Pide la miniatura de «url» para «contenedor». «sinVista»: texto si no se puede generar.
    encolarMiniatura(url, contenedor, nombre, sinVista = idioma.texto("comun.sin_vista_previa")) {
        // El Web Worker resuelve las rutas relativas desde su propia carpeta (nucleo/),
        // así que se le pasa la dirección completa.
        const tarea = {url: new URL(url, document.baseURI).href, contenedor, nombre, sinVista};
        if (!window.Worker) {
            this.mostrarMiniatura(tarea, tarea.url);
            return;
        }
        this.iniciarTrabajadores();
        if (!window.IntersectionObserver) {
            this.colaMiniaturas.push(tarea);
            setTimeout(() => this.procesarCola(), 0);
            return;
        }
        // Entra en la cola cuando está a menos de 400 px de verse.
        this.observadorMiniaturas ??= new IntersectionObserver((entradas) => {
            entradas.filter((entrada) => entrada.isIntersecting).forEach((entrada) => {
                this.observadorMiniaturas.unobserve(entrada.target);
                const pendiente = entrada.target.tareaMiniatura;
                delete entrada.target.tareaMiniatura;
                if (pendiente) {
                    this.colaMiniaturas.push(pendiente);
                }
            });
            this.procesarCola();
        }, {rootMargin: "400px"});
        contenedor.tareaMiniatura = tarea;
        this.observadorMiniaturas.observe(contenedor);
    }

    // Reparte la cola entre los trabajadores libres (cada uno, una miniatura a la vez).
    procesarCola() {
        for (const trabajador of this.trabajadores || []) {
            while (trabajador.tarea === null && this.colaMiniaturas.length > 0) {
                const tarea = this.colaMiniaturas.shift();
                if (!tarea.contenedor.isConnected) {
                    continue;
                }
                const id = this.siguienteTarea++;
                this.tareasEnCurso.set(id, tarea);
                trabajador.tarea = id;
                trabajador.postMessage({id, url: tarea.url});
            }
        }
    }

    terminarTarea(trabajador, resultado) {
        const tarea = this.tareasEnCurso.get(resultado.id);
        this.tareasEnCurso.delete(resultado.id);
        trabajador.tarea = null;
        // Si mientras tanto se ha cambiado de vista, el resultado se descarta.
        if (tarea && tarea.contenedor.isConnected) {
            if (resultado.kind === "image") {
                const url = URL.createObjectURL(resultado.blob);
                (this.urlsMiniaturas ??= []).push(url);
                this.mostrarMiniatura(tarea, url);
            } else {
                tarea.contenedor.textContent = tarea.sinVista;
            }
        }
        this.procesarCola();
    }

    mostrarMiniatura({contenedor, nombre}, origen) {
        const imagen = document.createElement("img");
        imagen.src = origen;
        imagen.alt = nombre;
        imagen.decoding = "async";
        imagen.loading = "lazy";
        contenedor.replaceChildren(imagen);
    }

    // E-36: nombres visibles de lo que viene de la base de datos. Si hay traducción en el
    // fichero de idioma se usa; si no (una tabla o columna nueva), el nombre capitalizado.
    nombreTabla(tabla) {
        return idioma.textoOpcional("tablas." + tabla, this.capitalizar(tabla));
    }

    nombreCampo(campo) {
        return idioma.textoOpcional("campos." + campo, this.capitalizar(campo));
    }

    // E-29: el cargo básico y las comisiones de sus cargos, sin repetir («Monitor · Tesorería»);
    // con varios cargos la lista completa no cabría en el móvil. Un cargo sin comisión (o con
    // la comisión desactivada) sale con su nombre, para que no desaparezca.
    nombreCargos(usuario) {
        const nombres = (usuario?.roles || []).map((rol) => rol.comision?.nombre || rol.nombre);
        return [...new Set(nombres)].join(" · ");
    }

    // E-50: esqueleto mientras llegan los datos: la silueta gris de lo que va a salir, con un
    // brillo que la recorre (estilo.css, «ANIMACIONES»). forma: «tarjetas» (rejilla de cuatro)
    // o «filas» (lista de cuatro). Los lectores de pantalla oyen «Cargando…» (role=status).
    crearEsqueleto(forma = "filas") {
        const esqueleto = document.createElement("div");
        esqueleto.className = "esqueleto esqueleto-" + forma;
        esqueleto.setAttribute("role", "status");
        const texto = document.createElement("span");
        texto.className = "texto-oculto";
        texto.textContent = idioma.texto("comun.cargando");
        esqueleto.appendChild(texto);
        for (let i = 0; i < 4; i++) {
            const pieza = document.createElement("span");
            pieza.className = "pieza-esqueleto";
            pieza.setAttribute("aria-hidden", "true");
            esqueleto.appendChild(pieza);
        }
        return esqueleto;
    }

    // E-27: cabecera común de las ventanas (#modal-formulario): el título y, si los hay,
    // otros elementos fijos (p. ej., las pestañas de la documentación). Se queda arriba
    // mientras el contenido se desplaza (estilo.css, «.modal-cabecera»).
    crearCabeceraModal(texto, ...extras) {
        // div y no header: «header» tiene estilos globales de la barra superior (texto
        // blanco, z-index 10, se oculta al imprimir) que tapaban el título y la ×.
        const cabecera = document.createElement("div");
        cabecera.className = "modal-cabecera";
        const titulo = document.createElement("h2");
        titulo.id = "modal-formulario-titulo";
        titulo.textContent = texto;
        cabecera.append(titulo, ...extras);
        return cabecera;
    }

    capitalizar(texto) {
        return String(texto)
            .replaceAll("_", " ")
            .toLowerCase()
            // «\b» no cuenta las letras con tilde: de «miércoles» salía «MiéRcoles».
            .replace(/(?<![\p{L}\p{N}])\p{L}/gu, function (letra) {
                return letra.toUpperCase();
            });
    }

    limiteTexto(tipo) {
        let coincidencia = String(tipo).match(
            /^(?:VARCHAR|CHAR)\s*\(\s*(\d+)\s*\)/i
        );
        return coincidencia === null ? null : Number(coincidencia[1]);
    }

    // Si la sesión se ha cerrado por inactividad (E-18), se vuelve a la pantalla de acceso.
    comprobarSesion(respuesta, datos) {
        if (respuesta.status === 401 && datos && datos.sesion_caducada) {
            this.saliendo = true;
            window.location.href = "login.html?caducada=1";
        }
        // E-52: la contraseña se ha cambiado desde otra sesión (o la ha cambiado la administración).
        if (respuesta.status === 401 && datos && datos.contrasena_cambiada) {
            this.saliendo = true;
            window.location.href = "login.html?contrasena=1";
        }
        // E-41: la visita al álbum se ha cerrado (inactividad, contraseña nueva o álbum cerrado).
        if (respuesta.status === 401 && datos && datos.album_cerrado) {
            this.saliendo = true;
            window.location.href = "album.html?caducada=1";
        }
        // E-52: contraseña provisional; el servidor no deja hacer nada hasta cambiarla.
        if (respuesta.status === 403 && datos && datos.contrasena_pendiente) {
            this.saliendo = true;
            window.location.href = "contrasena.html";
        }
        // E-37: hay una política de privacidad sin aceptar; el servidor no deja hacer nada más.
        if (respuesta.status === 403 && datos && datos.politica_pendiente) {
            this.saliendo = true;
            window.location.href = "privacidad.html";
        }
    }

    // E-37: pinta la política de privacidad: [{titulo, texto}]. Cada línea del texto es un
    // párrafo y las que empiezan por «- » forman una lista. Con textContent, nunca HTML.
    pintarPolitica(contenedor, contenido) {
        contenedor.replaceChildren();
        contenido.forEach((apartado) => {
            const titulo = document.createElement("h3");
            titulo.textContent = apartado.titulo;
            contenedor.appendChild(titulo);
            let lista = null;
            apartado.texto.split("\n").forEach((linea) => {
                if (linea.startsWith("- ")) {
                    if (!lista) {
                        lista = document.createElement("ul");
                        contenedor.appendChild(lista);
                    }
                    const elemento = document.createElement("li");
                    elemento.textContent = linea.slice(2);
                    lista.appendChild(elemento);
                    return;
                }
                lista = null;
                const parrafo = document.createElement("p");
                parrafo.textContent = linea;
                contenedor.appendChild(parrafo);
            });
        });
    }

    // E-19: fetch solo falla sin respuesta (sin conexión o servidor caído): en lugar del mensaje
    // del navegador («Failed to fetch»), uno propio.
    // E-36: con el idioma de la página, para que el servidor conteste en el mismo.
    // Tras guardar algo, lo recordado puede no valer: la siguiente pantalla lo pide.
    olvidar() {
        this.cambios++;
        this.memoria.clear();
    }

    pedir(url, opciones = {}) {
        const cabeceras = new Headers(opciones.headers || {});
        cabeceras.set("X-Ingeriar-Idioma", idioma.codigo);
        const guarda = Boolean(opciones.method) && opciones.method !== "GET";
        if (guarda) {
            this.olvidar();
        }
        return fetch(url, {...opciones, headers: cabeceras}).finally(() => guarda && this.olvidar()).catch(() => {
            const error = new Error(idioma.texto("pwa.sin_conexion_peticion"));
            error.sinConexion = true;
            throw error;
        });
    }

    // ---------- E-79: pantallas al momento ----------

    // Abre una pantalla con lo último que se recibió, sin esperar, y a la vez lo pide otra vez: si ha
    // cambiado, la vuelve a pintar con repintar(). La primera vez espera a los datos, como siempre. Si
    // mientras tanto se abre otra pantalla, lo que llegue para esta no se pinta encima.
    // Solo vale para lo que pintar() pide nada más empezar, y para las listas de CON_MEMORIA.
    abrirPantalla(pintar, repintar = pintar) {
        const turno = ++this.turno;
        const usadas = new Map();
        const ejecutar = (accion) => {
            const antes = this.apertura;
            this.apertura = {turno, usadas};
            try {
                return accion();
            } finally {
                this.apertura = antes;
            }
        };
        const resultado = ejecutar(pintar);
        if (turno !== this.turno) {
            return resultado;
        }
        // Lo que ya se había visto no vuelve a entrar con una animación.
        document.body.classList.toggle("sin-entrada", usadas.size > 0);
        if (usadas.size) {
            Promise.all([...usadas].map(([url, texto]) => this.obtenerJson(url).then((datos) => JSON.stringify(datos) !== texto)))
                .then((cambios) => {
                    const seccion = document.querySelector("main > section");
                    // Si ya se está escribiendo (en un buscador, por ejemplo), no se quita de debajo.
                    if (turno !== this.turno || !cambios.includes(true) || seccion.contains(document.activeElement?.closest("input, textarea, select"))) {
                        return null;
                    }
                    const {scrollTop} = seccion;
                    return Promise.resolve(ejecutar(repintar)).then(() => {
                        seccion.scrollTop = scrollTop;
                    });
                })
                .catch((error) => {
                    // Sin conexión se queda lo que se ve. Si el servidor dice que no, se enseña su error.
                    if (error.estado && turno === this.turno) {
                        this.memoria.clear();
                        ejecutar(repintar);
                    }
                });
        }
        return resultado;
    }

    // Pide antes de tiempo lo que se va a necesitar. Si falla, ya se pedirá al abrir la pantalla.
    precargar(urls) {
        urls.filter((url) => !this.memoria.has(url)).forEach((url) => this.obtenerJson(url).catch(() => {}));
    }

    obtenerJson(url) {
        const {apertura} = this;
        if (!apertura) {
            return this.pedirJson(url);
        }
        const texto = this.memoria.get(url);
        if (texto) {
            apertura.usadas.set(url, texto);
            return Promise.resolve(JSON.parse(texto));
        }
        const siSigue = (seguir) => (valor) => (apertura.turno === this.turno ? seguir(valor) : new Promise(() => {}));
        return this.pedirJson(url).then(siSigue((datos) => datos), siSigue((error) => {
            throw error;
        }));
    }

    // E-95: error de una respuesta que no ha ido bien. Con 4xx, el mensaje dice qué dato corregir y
    // «campo», cuál es. Con 5xx (o si no llega JSON) ha fallado el servidor, y se dice así.
    errorRespuesta(respuesta, datos, porDefecto) {
        const servidor = respuesta.status >= 500 || datos === null;
        let mensaje = datos?.error || (servidor ? "" : idioma.texto(porDefecto));
        if (servidor && !datos?.error_servidor) {
            mensaje = mensaje
                ? idioma.texto("comun.error_servidor_detalle", {detalle: mensaje})
                : idioma.texto("comun.error_servidor");
        }
        const error = new Error(mensaje);
        error.estado = respuesta.status;
        error.servidor = servidor;
        error.campo = datos?.campo || null;
        return error;
    }

    // Lo mismo para las rutas que responden los errores en texto (api/archivo.php).
    errorTexto(respuesta, porDefecto) {
        return respuesta.text().then((mensaje) => {
            // El servidor ya dice «Error del servidor» en los fallos que no ha previsto.
            const previsto = mensaje.startsWith(idioma.texto("comun.error_servidor_inicio"));
            return this.errorRespuesta(respuesta, {error: mensaje, error_servidor: previsto}, porDefecto);
        });
    }

    pedirJson(url) {
        const {cambios} = this;
        return this.pedir(url).then((respuesta) => {
            return respuesta.json().catch(() => ({})).then((datos) => {
                this.comprobarSesion(respuesta, datos);
                // E-19: sin conexión, el service worker da la última copia guardada (con su hora)
                // o un 503 con «sin_conexion» si nunca se guardó.
                const copia = respuesta.headers.get("X-Ingeriar-Copia");
                if (copia && typeof pwa !== "undefined") {
                    pwa.marcarCopia(copia);
                }
                if (respuesta.status === 503 && datos.sin_conexion) {
                    throw new Error(idioma.texto("pwa.sin_datos_guardados"));
                }
                if (!respuesta.ok) {
                    throw this.errorRespuesta(respuesta, datos, "comun.error_obtener");
                }
                // Si entretanto se ha guardado algo, puede ser de antes.
                if (IngeriarUtilidades.CON_MEMORIA.test(url) && cambios === this.cambios) {
                    this.memoria.set(url, JSON.stringify(datos));
                }
                return datos;
            });
        });
    }

    enviarFormulario(url, datos) {
        return this.pedir(url, {
            method: "POST",
            body: datos
        }).then((respuesta) => {
            return respuesta.json().catch(() => null).then((resultado) => {
                this.comprobarSesion(respuesta, resultado);
                if (!respuesta.ok || !resultado || resultado.error) {
                    throw this.errorRespuesta(respuesta, resultado, "comun.error_operacion");
                }
                return resultado;
            });
        });
    }

    // Envía un archivo a una ruta que responde los errores en texto, no en JSON
    // (api/archivo.php: circulares y, desde E-21, autorizaciones de ausencia).
    enviarArchivo(url, datos) {
        return this.pedir(url, {method: "POST", body: datos}).then((respuesta) => respuesta.ok
            ? respuesta.json()
            : this.errorTexto(respuesta, "comun.error_entregar").then((error) => {
                throw error;
            }));
    }

    enviarJson(url, datos) {
        return this.pedir(url, {
            method: "POST",
            headers: {"Content-Type": "application/json"},
            body: JSON.stringify(datos)
        }).then((respuesta) => {
            return respuesta.json().catch(() => null).then((resultado) => {
                this.comprobarSesion(respuesta, resultado);
                if (!respuesta.ok || !resultado || resultado.error) {
                    // E-19: la cola de respuestas distingue un rechazo (4xx) de un fallo del servidor.
                    const error = this.errorRespuesta(respuesta, resultado, "comun.error_operacion");
                    // E-65: lo que hay guardado, si otra persona lo ha cambiado a la vez.
                    error.actual = resultado?.actual;
                    throw error;
                }
                return resultado;
            });
        });
    }

    // Clase CSS del color de un tipo de evento: «reunión de familias» → cal-evento-reunion-de-familias.
    claseTipoEvento(codigo) {
        return "cal-evento-" + (String(codigo || "otro")
            .normalize("NFD")
            .replace(/[\u0300-\u036f]/g, "")
            .toLowerCase()
            .replace(/[^a-z0-9]+/g, "-")
            .replace(/^-|-$/g, "") || "otro");
    }

    // E-40: aviso «Los campos marcados con * son obligatorios» al principio del formulario,
    // solo si tiene algún campo obligatorio (los Sí/No no cuentan: siempre tienen uno marcado).
    // El asterisco lo pone el CSS a partir del atributo required.
    avisoObligatorios(formulario) {
        formulario.querySelector(":scope > .aviso-obligatorios")?.remove();
        if (!formulario.querySelector(".campo :is(input, select, textarea):required:not(.campo-si-no *)")) {
            return;
        }
        const aviso = document.createElement("p");
        aviso.className = "aviso-obligatorios";
        aviso.textContent = idioma.texto("formulario.aviso_obligatorios");
        formulario.prepend(aviso);
    }

    // E-95: el error se enseña dentro del formulario, sin borrar lo escrito: debajo del campo si se
    // sabe cuál es, o en el pie, encima de los botones.
    mostrarErrorFormulario(formulario, error) {
        this.quitarErrorFormulario(formulario);
        const aviso = document.createElement("p");
        aviso.className = "error-formulario";
        aviso.id = "error-formulario";
        aviso.setAttribute("role", "alert");
        aviso.textContent = error.message;
        const control = error.campo ? formulario.elements[error.campo] : null;
        const caja = control instanceof HTMLElement ? control.closest(".campo") : null;
        if (caja) {
            caja.appendChild(aviso);
            control.setAttribute("aria-invalid", "true");
            control.setAttribute("aria-describedby", aviso.id);
            control.addEventListener("input", () => this.quitarErrorFormulario(formulario), {once: true});
            control.focus();
        } else {
            aviso.classList.add("error-general");
            // Dentro del pie, que está siempre a la vista aunque el formulario sea largo.
            formulario.querySelector(".acciones-formulario").prepend(aviso);
        }
    }

    quitarErrorFormulario(formulario) {
        formulario.querySelectorAll(".error-formulario").forEach((aviso) => aviso.remove());
        formulario.querySelectorAll("[aria-invalid]").forEach((control) => {
            control.removeAttribute("aria-invalid");
            control.removeAttribute("aria-describedby");
        });
    }

    // Pie de un apartado de Configuración con su botón Guardar (E-18). Marca el apartado
    // al cambiar algo («Cambios sin guardar») y lo desmarca al guardar. Los campos dentro de
    // un elemento con data-sin-cambios (por ejemplo, el alta de un cargo) no cuentan.
    crearAccionesGuardar(caja, alGuardar, texto = idioma.texto("comun.guardar")) {
        const acciones = document.createElement("div");
        acciones.className = "acciones-caja";
        const aviso = document.createElement("span");
        aviso.className = "aviso-cambios";
        aviso.textContent = idioma.texto("comun.cambios_sin_guardar");
        aviso.hidden = true;
        const boton = document.createElement("button");
        boton.type = "button";
        boton.className = "boton boton-crear";
        boton.textContent = texto;
        acciones.append(aviso, boton);
        const marcar = (evento) => {
            if (!evento.target.closest("[data-sin-cambios]")) {
                caja.dataset.cambios = "1";
                aviso.hidden = false;
            }
        };
        caja.addEventListener("input", marcar);
        caja.addEventListener("change", marcar);
        boton.onclick = () => {
            boton.disabled = true;
            Promise.resolve()
                .then(alGuardar)
                .then(() => {
                    delete caja.dataset.cambios;
                    aviso.hidden = true;
                })
                .catch((error) => alert(error.message))
                .finally(() => {
                    boton.disabled = false;
                });
        };
        return acciones;
    }

    // E-74: cambia un contenido por otro como si se pasara una página. direccion: 1 = el nuevo entra
    // por la derecha; -1 = por la izquierda. buscar() devuelve los elementos que se deslizan, en el
    // mismo orden antes y después de pintar().
    deslizar(direccion, buscar, pintar) {
        if (window.matchMedia("(prefers-reduced-motion:reduce)").matches) {
            pintar();
            return;
        }
        const fotos = buscar().map((elemento) => elemento.cloneNode(true));
        pintar();
        const opciones = {duration: IngeriarUtilidades.DESLIZAR, easing: "ease-out"};
        buscar().forEach((nuevo, indice) => {
            const foto = fotos[indice];
            if (!foto) {
                return;
            }
            const padre = nuevo.parentElement;
            // Lo viejo es solo una imagen: no se puede usar ni repite identificadores.
            foto.inert = true;
            foto.querySelectorAll("[id]").forEach((elemento) => elemento.removeAttribute("id"));
            // Antes de medir: con esta clase las posiciones se cuentan desde el padre.
            padre.classList.add("deslizando");
            Object.assign(foto.style, {position: "absolute", margin: "0", left: nuevo.offsetLeft + "px",
                top: nuevo.offsetTop + "px", width: nuevo.offsetWidth + "px"});
            padre.appendChild(foto);
            const mover = (elemento, desde, hasta) => elemento.animate(
                [{transform: `translateX(${desde}%)`}, {transform: `translateX(${hasta}%)`}], opciones);
            mover(nuevo, 100 * direccion, 0);
            const acabar = () => {
                foto.remove();
                if (!padre.querySelector(":scope > [inert]")) {
                    padre.classList.remove("deslizando");
                }
            };
            mover(foto, 0, -100 * direccion).finished.then(acabar, acabar);
        });
    }

    // Pasar el dedo de lado: accion(1) hacia la izquierda (lo siguiente) y accion(-1) hacia la derecha.
    alPasarDedo(elemento, accion) {
        let inicio = null;
        elemento.addEventListener("touchstart", (evento) => {
            const toque = evento.touches[0];
            // Junto al borde es el gesto de «atrás» del móvil.
            inicio = evento.touches.length === 1 && toque.clientX > 24 && toque.clientX < innerWidth - 24 ? toque : null;
        }, {passive: true});
        elemento.addEventListener("touchend", (evento) => {
            if (!inicio) {
                return;
            }
            const x = evento.changedTouches[0].clientX - inicio.clientX;
            const y = evento.changedTouches[0].clientY - inicio.clientY;
            inicio = null;
            if (Math.abs(x) > 60 && Math.abs(x) > 2 * Math.abs(y)) {
                accion(x < 0 ? 1 : -1);
            }
        }, {passive: true});
    }
}

const utilidades = new IngeriarUtilidades();
