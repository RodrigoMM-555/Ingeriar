// E-62 a E-67 y E-72: pantallas de Reuniones. Las piezas (cabecera, lista de puntos, detalle y
// formularios) las usa también el móvil (movil/reuniones.js), que las coloca en sus pantallas.
// Los botones solo salen si se puede; el servidor lo vuelve a comprobar.
class IngeriarReuniones {
    // Claves de las entradas del menú, en su orden (las mismas que en superapi.php).
    static PANTALLAS = ["reunion", "puntos", "actas"];
    // Código del bloque del menú que manda el servidor a quien puede verlo.
    static GRUPO_MENU = "_reuniones";

    // alCambiar: qué hacer después de guardar o borrar (por defecto, volver a pintar la vista).
    constructor({utilidades, datos, contenedor, alCambiar = null}) {
        this.utilidades = utilidades;
        this.datos = datos;
        this.contenedor = contenedor;
        this.alCambiar = alCambiar || (() => this.cargar("reunion"));
        // Punto abierto a la derecha, en el ordenador.
        this.idPunto = null;
        // Hacia dónde se desliza la pantalla la próxima vez que se pinte (0 = no se desliza).
        this.direccion = 0;
        this.tareas = new IngeriarTareasReunion(this);
        this.actas = new IngeriarActasReunion(this);
        // Cómo se abre una reunión desde los archivos (lo cambia el móvil).
        this.abrirReunion = (id) => {
            this.datos.idReunion = id;
            document.querySelector('#entidades a[data-clave="reunion"]')?.click();
        };
    }

    puedeGestionar() {
        return this.utilidades.tienePermiso("reuniones.gestionar");
    }

    cargar(pantalla) {
        if (pantalla === "reunion") {
            return this.datos.cargarReunion().then(() => this.render());
        }
        return this.actas.pintar(this.preparar(pantalla), pantalla);
    }

    // Vacía la vista y pone el título. Devuelve la sección.
    preparar(pantalla) {
        const seccion = document.querySelector(this.contenedor);
        seccion.className = "vista vista-reuniones";
        seccion.replaceChildren(this.crear("h2", "", idioma.texto("menu." + pantalla)));
        return seccion;
    }

    // Ordenador: la lista a la izquierda y el punto abierto a la derecha. Si la pantalla ya está
    // pintada, cambia solo lo necesario: puede haber alguien escribiendo.
    render() {
        if (!this.columnas?.isConnected) {
            this.cabecera = this.crear("div", "");
            this.columnas = this.crear("div", "columnas-reunion");
            this.lista = this.crear("div", "lista-reunion");
            this.detalle = this.crear("div", "detalle-reunion");
            this.columnas.append(this.lista, this.detalle);
            this.preparar("reunion").append(this.cabecera, this.columnas);
        }
        this.pintarPasando(this.columnas.parentElement, () => {
            const cabecera = this.crearCabecera();
            this.cabecera.replaceWith(cabecera);
            this.cabecera = cabecera;
            this.lista.replaceChildren(...this.crearListas((id) => this.abrirPunto(id)));
            this.abrirPunto(this.idPunto);
        });
        const columnas = this.columnas;
        this.datos.vigilar(() => columnas.isConnected && columnas === this.columnas, () => this.render());
    }

    abrirPunto(id) {
        this.idPunto = id;
        const punto = this.datos.punto(id);
        this.lista.querySelectorAll(".fila-punto").forEach((fila) =>
            fila.setAttribute("aria-pressed", String(fila.dataset.punto === String(id))));
        const ficha = this.detalle.firstElementChild;
        if (punto && ficha?.dataset.punto === String(id)) {
            this.actualizarDetalle(ficha, punto);
        } else {
            this.detalle.replaceChildren(punto
                ? this.crearDetalle(punto)
                : this.crear("p", "sin-datos", idioma.texto("reuniones.elige_punto")));
        }
    }

    // ---------- Piezas ----------

    crear(etiqueta, clase, texto) {
        const elemento = document.createElement(etiqueta);
        elemento.className = clase;
        if (texto !== undefined && texto !== null) {
            elemento.textContent = texto;
        }
        return elemento;
    }

    boton(texto, clase, accion) {
        const boton = this.crear("button", "boton " + clase, texto);
        boton.type = "button";
        boton.onclick = accion;
        return boton;
    }

    fechaReunion(reunion) {
        return idioma.fechaHora(reunion.fecha, {
            weekday: "long", day: "numeric", month: "long", hour: "2-digit", minute: "2-digit"
        });
    }

    fechaCorta(reunion) {
        return idioma.fechaHora(reunion.fecha, {day: "numeric", month: "short", hour: "2-digit", minute: "2-digit"});
    }

    // La ficha de la reunión y las acciones. Todo tiene un sitio fijo, haya o no algo que enseñar
    // (E-74): al pasar de una reunión a otra nada salta, y solo crece si hay mucha información.
    crearCabecera() {
        const {reunion} = this.datos;
        const cabecera = this.crear("div", "cabecera-reunion");
        const ficha = this.crear("div", "ficha-reunion vista-superficie");
        const datos = this.crear("div", "datos-reunion");
        const pie = this.crear("div", "botones-reunion pie-reunion");
        if (reunion) {
            datos.appendChild(this.datos.abierta() ? this.crearAsistencia(reunion) : this.crearPapeles(reunion));
            if (this.puedeGestionar() && this.datos.abierta()) {
                pie.append(
                    this.boton(idioma.texto("reuniones.empezar"), "boton-crear", () => this.empezar(reunion)),
                    this.boton(idioma.texto("comun.editar"), "boton-editar", () => this.formularioReunion(reunion)),
                    this.boton(idioma.texto("reuniones.anular"), "boton-borrar", () => this.anular(reunion))
                );
            }
            if (this.datos.yo.encargado) {
                pie.append(
                    this.boton(idioma.texto("reuniones.asistencia"), "boton-cancelar", () => this.ventanaAsistencia(reunion)),
                    this.boton(idioma.texto("reuniones.terminar"), "boton-borrar", () => this.ventanaTerminar(reunion))
                );
            }
            pie.append(...this.actas.botonesReunion(reunion));
        } else {
            datos.appendChild(this.crear("p", "texto-sin-reunion", idioma.texto("reuniones.sin_reunion_ayuda")));
        }
        datos.appendChild(pie);
        ficha.append(this.crearNavegacion(), datos);
        const acciones = this.crear("div", "botones-reunion");
        acciones.appendChild(this.boton(idioma.texto("reuniones.nuevo_punto"), "boton-crear", () => this.formularioPunto(null)));
        if (this.puedeGestionar()) {
            acciones.append(
                this.boton(idioma.texto("reuniones.crear_reunion"), "boton-cancelar", () => this.crearReunion()),
                this.boton(idioma.texto("reuniones.apartados"), "boton-cancelar", () => this.ventanaApartados())
            );
        }
        // Sale con cualquier reunión delante: así, al pasar de una a otra, nada se mueve.
        if (this.datos.por_revisar.length) {
            cabecera.appendChild(this.actas.crearAviso(this.datos.por_revisar));
        }
        cabecera.append(ficha, acciones);
        this.utilidades.alPasarDedo(ficha, (direccion) => this.pasar(direccion));
        return cabecera;
    }

    // Como en el calendario: una flecha a cada lado y, en medio, qué reunión se está viendo.
    crearNavegacion() {
        const {reunion, proxima} = this.datos;
        const navegacion = this.crear("div", "navegacion-reunion");
        const titulo = this.crear("div", "titulo-reunion");
        const situacion = this.crear("div", "situacion-reunion");
        if (reunion) {
            const esProxima = reunion.id === proxima;
            const estado = this.datos.abierta() ? (esProxima ? "proxima" : "mas_adelante") : "estado_" + reunion.estado;
            const etiqueta = this.crear("span", "estado-reunion", idioma.texto("reuniones." + estado));
            etiqueta.dataset.estado = this.datos.enCurso() ? "en_curso" : estado;
            situacion.appendChild(etiqueta);
            if (!esProxima) {
                situacion.appendChild(this.boton(
                    idioma.texto(this.datos.otras.some((otra) => otra.estado === "en_curso") ? "reuniones.ir_en_curso" : "reuniones.ir_proxima"),
                    "enlace-reunion",
                    () => this.verReunion(null, this.datos.abierta() ? -1 : 1)));
            }
        }
        titulo.append(
            this.crear("strong", "fecha-reunion", reunion ? this.fechaReunion(reunion) : idioma.texto("reuniones.vacio_reunion")),
            this.crear("span", "lugar-reunion", reunion ? reunion.lugar || idioma.texto("reuniones.sin_lugar") : ""),
            situacion
        );
        const flecha = (direccion, icono, vecina, texto) => {
            const boton = iconos.ponerEn(this.boton("", "boton-navegacion-calendario", () => this.pasar(direccion)), icono);
            boton.dataset.direccion = direccion;
            boton.disabled = !vecina;
            const nombre = idioma.texto(texto) + (vecina?.fecha ? ": " + this.fechaCorta(vecina) : "");
            boton.setAttribute("aria-label", nombre);
            boton.title = nombre;
            return boton;
        };
        navegacion.append(
            flecha(-1, "anterior", this.datos.anterior, "reuniones.anterior"),
            titulo,
            flecha(1, "siguiente", this.datos.siguiente, "reuniones.siguiente")
        );
        return navegacion;
    }

    // A la reunión anterior (-1) o a la siguiente (1), si hay.
    pasar(direccion) {
        const vecina = direccion < 0 ? this.datos.anterior : this.datos.siguiente;
        if (vecina) {
            this.verReunion(vecina.id, direccion);
        }
    }

    // null = la que toque: la que está en curso o la próxima.
    verReunion(id, direccion = 0) {
        this.datos.idReunion = id;
        this.idPunto = null;
        this.direccion = direccion;
        this.alCambiar();
    }

    // Pinta la pantalla, deslizándola si se viene de otra reunión.
    pintarPasando(raiz, pintar) {
        const {direccion} = this;
        this.direccion = 0;
        if (!direccion) {
            pintar();
            return;
        }
        this.utilidades.deslizar(direccion, () =>
            [...raiz.querySelectorAll(".titulo-reunion, .datos-reunion, .columnas-reunion")], pintar);
        // La flecha se ha vuelto a crear: se le devuelve el foco para seguir con el teclado.
        raiz.querySelector(`.navegacion-reunion [data-direccion="${direccion}"]`)?.focus({preventScroll: true});
    }

    // Opciones de las que se elige una, juntas en una sola pieza para que no parezcan botones de hacer
    // algo. opciones: [[valor, texto, clase], …].
    crearSelector(pregunta, opciones, actual, alElegir) {
        const fila = this.crear("div", "fila-selector");
        const grupo = this.crear("div", "selector-reunion");
        grupo.setAttribute("role", "group");
        grupo.setAttribute("aria-label", pregunta);
        opciones.forEach(([valor, texto, clase = ""]) => {
            const boton = this.crear("button", "opcion-selector " + clase, texto);
            boton.type = "button";
            boton.setAttribute("aria-pressed", String(valor === actual));
            boton.onclick = () => alElegir(valor, boton);
            grupo.appendChild(boton);
        });
        fila.append(this.crear("span", "", pregunta), grupo);
        return fila;
    }

    // Una línea con nombres. Sin nadie también sale, para que no cambie el tamaño.
    lineaNombres(texto, nombres) {
        return this.crear("p", "pie-punto", nombres.length
            ? idioma.texto("reuniones." + texto, {n: nombres.length, nombres: nombres.join(", ")})
            : idioma.texto("reuniones." + texto + "_nadie"));
    }

    // Los puntos de la reunión por apartados y, si hay, los que están en espera.
    crearListas(alPulsar) {
        const partes = this.tareas.crearPorRevisar();
        const {reunion, puntos, espera} = this.datos;
        if (reunion) {
            partes.push(this.crear("h3", "titulo-lista-puntos", idioma.texto("reuniones.puntos_reunion")));
            partes.push(...(puntos.length
                ? this.crearGrupos(puntos, alPulsar)
                : [this.crear("p", "sin-puntos", idioma.texto("reuniones.sin_puntos"))]));
        }
        if (espera.length || !reunion) {
            partes.push(this.crear("h3", "titulo-lista-puntos", idioma.texto("reuniones.en_espera")));
            partes.push(...(espera.length
                ? this.crearGrupos(espera, alPulsar)
                : [this.crear("p", "sin-puntos", idioma.texto("reuniones.sin_espera"))]));
        }
        return partes;
    }

    crearGrupos(puntos, alPulsar) {
        return IngeriarDatosReuniones.agrupar(puntos).map((grupo) => {
            const bloque = this.crear("div", "grupo-puntos");
            bloque.appendChild(this.crear("h4", "nombre-apartado", grupo.nombre || idioma.texto("reuniones.sin_apartado")));
            grupo.puntos.forEach((punto) => {
                const fila = this.crear("button", "fila-punto" + (punto.tachado ? " punto-tachado" : "")
                    + (punto.movido ? " punto-movido" : ""));
                fila.type = "button";
                fila.dataset.punto = punto.id;
                fila.appendChild(this.crear("strong", "", punto.titulo));
                const pie = this.crear("span", "pie-punto", punto.autor + (punto.respuestas.length
                    ? " · " + idioma.texto("reuniones.n_respuestas", {n: punto.respuestas.length}) : ""));
                pie.append(...this.etiquetas(punto));
                fila.appendChild(pie);
                fila.onclick = () => alPulsar(punto.id);
                bloque.appendChild(fila);
            });
            return bloque;
        });
    }

    // Con un espacio delante de cada una, para que se lean separadas.
    etiquetas(punto) {
        return [
            punto.pedagogico && ["etiqueta-pedagogico", "pedagogico"],
            punto.tachado && ["etiqueta-punto", "tratado"],
            punto.movido && ["etiqueta-punto", "movido"],
            punto.improvisado && ["etiqueta-punto", "improvisado"]
        ].filter(Boolean).flatMap(([clase, texto]) => [" ", this.crear("span", clase, idioma.texto("reuniones." + texto))]);
    }

    // La ficha de un punto, en partes que actualizarDetalle() puede cambiar por separado.
    crearDetalle(punto) {
        const ficha = this.crear("article", "ficha-punto vista-superficie");
        ficha.dataset.punto = punto.id;
        this.actualizarDetalle(ficha, punto);
        return ficha;
    }

    // [[nombre, función que la crea], …], en su orden. Una parte puede no tener nada que enseñar (null).
    partesDetalle(punto) {
        const partes = {datos: () => this.crearDatosPunto(punto)};
        // Solo tienen acta los puntos de una reunión que ya ha empezado.
        if (punto.reunion !== null && punto.reunion === this.datos.reunion?.id && !this.datos.abierta()) {
            this.datos.seguirTextos(punto);
            partes.acta = () => this.crearTextoActa(punto, "acta");
            partes.conclusion = () => this.crearTextoActa(punto, "conclusion");
        }
        partes.tareas = () => this.tareas.crearDePunto(punto);
        partes.respuestas = () => this.crearRespuestas(punto);
        return Object.entries(partes);
    }

    // Pinta las partes de una ficha o las pone al día. La parte en la que se está escribiendo no se
    // toca, ni se crea otra: un texto del acta solo avisa de sus cambios al último cuadro creado.
    actualizarDetalle(ficha, punto) {
        const enUso = (parte) => parte.contains(document.activeElement) && document.activeElement.matches("textarea")
            || Boolean(parte.sinGuardar?.());
        const viejas = new Map([...ficha.children].map((parte) => [parte.dataset.parte, parte]));
        let siguiente = ficha.firstElementChild;
        this.partesDetalle(punto).forEach(([nombre, crear]) => {
            const vieja = viejas.get(nombre);
            viejas.delete(nombre);
            if (vieja && enUso(vieja)) {
                siguiente = vieja.nextElementSibling;
                return;
            }
            const nueva = crear();
            if (nueva) {
                nueva.dataset.parte = nombre;
                ficha.insertBefore(nueva, vieja || siguiente);
            }
            if (vieja) {
                siguiente = vieja.nextElementSibling;
                vieja.remove();
            }
        });
        viejas.forEach((vieja) => enUso(vieja) || vieja.remove());
    }

    crearDatosPunto(punto) {
        const ficha = this.crear("div", "datos-punto");
        ficha.appendChild(this.crear("h3", "titulo-punto", punto.titulo));
        const pie = this.crear("p", "pie-punto", idioma.texto("reuniones.punto_de", {
            autor: punto.autor,
            apartado: punto.apartado_nombre || idioma.texto("reuniones.sin_apartado")
        }));
        pie.append(...this.etiquetas(punto));
        ficha.appendChild(pie);
        // Solo si se ha movido alguna vez: por qué reuniones ha pasado.
        if (punto.recorrido.some((paso) => paso.movido)) {
            ficha.appendChild(this.crear("p", "pie-punto", idioma.texto("reuniones.recorrido",
                {fechas: punto.recorrido.map((paso) => this.fechaCorta(paso)).join(" → ")})));
        }
        ficha.appendChild(this.crear("p", "explicacion-punto",
            punto.explicacion || idioma.texto("reuniones.sin_explicacion")));
        const botones = this.crear("div", "botones-reunion");
        if (this.datos.yo.encargado && punto.reunion === this.datos.reunion.id) {
            const cambiar = (accion, datos) => (evento) => {
                evento.currentTarget.disabled = true;
                this.enviarYSeguir(accion, {id: punto.id, reunion: punto.reunion, ...datos});
            };
            if (!punto.movido) {
                botones.appendChild(this.boton(idioma.texto(punto.tachado ? "reuniones.destachar" : "reuniones.tachar"),
                    punto.tachado ? "boton-cancelar" : "boton-crear", cambiar("tachar_punto", {tachado: !punto.tachado})));
            }
            if (!punto.tachado) {
                botones.appendChild(this.boton(idioma.texto(punto.movido ? "reuniones.devolver" : "reuniones.mover"),
                    "boton-cancelar", cambiar("mover_punto", {mover: !punto.movido})));
            }
        }
        if (punto.puede_editar) {
            botones.appendChild(this.boton(idioma.texto("comun.editar"), "boton-editar", () => this.formularioPunto(punto)));
        }
        if (punto.puede_borrar) {
            botones.appendChild(this.boton(idioma.texto("comun.borrar"), "boton-borrar", () => this.borrarPunto(punto)));
        }
        if (botones.childElementCount) {
            ficha.appendChild(botones);
        }
        return ficha;
    }

    // ---------- Reunión en curso (E-65) ----------

    // Guarda y, haya ido bien o mal, vuelve a cargar: si falla suele ser porque algo ha cambiado.
    enviarYSeguir(accion, datos) {
        return this.datos.enviar(accion, datos)
            .catch((error) => alert(error.message))
            .then(() => this.alCambiar());
    }

    // Quién la lleva, quién toma el acta y quién ha venido; y, en curso, el papel propio.
    crearPapeles(reunion) {
        const {asistencia, yo, relevadoPor} = this.datos;
        const bloque = this.crear("div", "asistencia-reunion");
        if (this.datos.enCurso()) {
            if (relevadoPor) {
                const aviso = this.crear("p", "aviso-reunion", idioma.texto("reuniones.relevado", {nombre: relevadoPor}));
                aviso.setAttribute("role", "status");
                bloque.appendChild(aviso);
            }
            // «mirando» se quitó en E-73, pero puede quedar guardado: es como no haber entrado.
            const actual = yo.encargado ? "encargado" : (yo.papel === "mirando" ? null : yo.papel);
            const papeles = ["encargado", "acta", "participante"].filter((papel) =>
                (papel !== "encargado" || this.puedeGestionar()) && (papel !== "acta" || yo.puede_acta));
            bloque.appendChild(this.crearSelector(
                idioma.texto(actual ? "reuniones.estas_como" : "reuniones.como_entras"),
                papeles.map((papel) => [papel, idioma.texto("reuniones.papel_" + papel)]),
                actual, (papel) => papel !== actual && this.entrar(reunion, papel)));
        }
        const nombres = (filtro) => asistencia.filter(filtro).map((persona) => persona.nombre);
        bloque.append(
            this.lineaNombres("lleva", reunion.encargado ? [reunion.encargado] : []),
            this.lineaNombres("toman_acta", nombres((persona) => persona.papel === "acta")),
            this.lineaNombres("asisten", nombres((persona) => persona.asistio))
        );
        return bloque;
    }

    empezar(reunion) {
        if (confirm(idioma.texto("reuniones.confirmar_empezar", {fecha: this.fechaReunion(reunion)}))) {
            this.enviarYSeguir("iniciar_reunion", {id: reunion.id});
        }
    }

    // Con otro encargado se pregunta antes de relevarlo.
    entrar(reunion, papel) {
        const relevar = papel === "encargado" && Boolean(reunion.encargado);
        if (relevar && !confirm(idioma.texto("reuniones.confirmar_relevo", {nombre: reunion.encargado}))) {
            return;
        }
        // Lo que se estuviera escribiendo se guarda antes de cambiar: después puede no haber permiso.
        this.datos.guardarTextos().then(() => {
            this.datos.relevadoPor = null;
            return this.enviarYSeguir("entrar", {id: reunion.id, papel, relevar});
        });
    }

    // Acta o conclusión de un punto: un cuadro que se guarda solo o, sin permiso, el texto. En los dos
    // casos se ve letra a letra lo que escriben los demás (E-72).
    crearTextoActa(punto, campo) {
        const texto = this.datos.textoDe(punto, campo);
        const pendiente = this.datos.hayTextoPendiente(punto, campo);
        if (!this.datos.yo.escribe_acta && !pendiente) {
            const lectura = this.crear("div", "texto-acta");
            const parrafo = this.crear("p", "explicacion-punto");
            const escribiendo = this.crear("p", "pie-punto escribiendo-acta");
            texto.alCambiar = () => {
                parrafo.textContent = texto.texto;
                this.pintarEscribiendo(escribiendo, texto);
                lectura.hidden = !texto.texto && escribiendo.hidden;
            };
            texto.alCambiar();
            lectura.append(this.crear("h4", "nombre-apartado", idioma.texto("reuniones." + campo)), parrafo, escribiendo);
            return lectura;
        }
        const bloque = this.crear("div", "texto-acta");
        const etiqueta = this.crear("label", "nombre-apartado", idioma.texto("reuniones." + campo));
        const cuadro = this.entrada("textarea", {rows: campo === "acta" ? 6 : 3, maxLength: 10000,
            value: texto.texto, id: "reuniones-" + campo});
        etiqueta.htmlFor = cuadro.id;
        const estado = this.crear("p", "pie-punto");
        estado.setAttribute("role", "status");
        const conflicto = this.crear("div", "conflicto-acta");
        const escribiendo = this.crear("p", "pie-punto escribiendo-acta");
        const cursores = new IngeriarCursores(cuadro);
        const seleccion = () => [cuadro.selectionStart, cuadro.selectionEnd];
        cuadro.oninput = () => texto.escribir(cuadro.value, seleccion());
        cuadro.addEventListener("compositionstart", () => texto.retener());
        cuadro.addEventListener("compositionupdate", () => texto.retener());
        cuadro.addEventListener("compositionend", () => setTimeout(() => texto.soltarRetenidos()));
        cuadro.onblur = () => {
            texto.soltarRetenidos();
            texto.moverCursor(null);
            texto.guardar();
        };
        ["keyup", "pointerup", "focus"].forEach((tipo) =>
            cuadro.addEventListener(tipo, () => setTimeout(() => document.activeElement === cuadro && texto.moverCursor(seleccion()))));
        const pintar = () => {
            if (cuadro.value !== texto.texto) {
                // El cursor propio se queda junto a la misma letra, aunque escriban antes de él.
                const operacion = IngeriarOperacionesTexto.diferencia(cuadro.value, texto.texto);
                const [inicio, fin] = seleccion().map((posicion) => IngeriarOperacionesTexto.mover(posicion, operacion));
                const {scrollTop, selectionDirection} = cuadro;
                cuadro.value = texto.texto;
                cuadro.setSelectionRange(inicio, fin, selectionDirection);
                cuadro.scrollTop = scrollTop;
            }
            cursores.pintar(texto.texto, texto.otros);
            this.pintarEscribiendo(escribiendo, texto);
            estado.textContent = texto.error || idioma.texto("reuniones." + texto.estado());
            estado.classList.toggle("error-acta", Boolean(texto.error));
            conflicto.hidden = !texto.conflicto;
            estado.hidden = Boolean(texto.conflicto);
            if (texto.conflicto && conflicto.dataset.revision !== String(texto.conflicto.revision)) {
                conflicto.dataset.revision = texto.conflicto.revision;
                const suyo = texto.conflicto.texto;
                const botones = this.crear("div", "botones-reunion");
                botones.append(
                    this.boton(idioma.texto("reuniones.juntar"), "boton-crear",
                        () => texto.resolver([suyo, texto.texto].filter(Boolean).join("\n\n"))),
                    this.boton(idioma.texto("reuniones.dejar_mio"), "boton-cancelar", () => texto.resolver(texto.texto)),
                    this.boton(idioma.texto("reuniones.dejar_suyo"), "boton-cancelar", () => texto.resolver(suyo))
                );
                conflicto.replaceChildren(
                    this.crear("strong", "", idioma.texto("reuniones.conflicto")),
                    this.crear("p", "explicacion-punto respuesta-punto", suyo || idioma.texto("reuniones.texto_vacio")),
                    botones
                );
            }
        };
        texto.alCambiar = pintar;
        pintar();
        bloque.sinGuardar = () => texto.pendiente() || Boolean(texto.conflicto);
        bloque.append(etiqueta, cursores.marco, escribiendo, estado, conflicto);
        return bloque;
    }

    // «Ana está escribiendo…», mientras lo hace.
    pintarEscribiendo(linea, texto) {
        const nombres = [...new Set(texto.escribiendo())];
        linea.hidden = !nombres.length;
        linea.textContent = nombres.length
            ? idioma.texto("reuniones.escribiendo", {n: nombres.length, nombres: nombres.join(", ")}) : "";
    }

    // El encargado corrige quién ha venido, también quien no ha usado la aplicación.
    ventanaAsistencia(reunion) {
        this.utilidades.obtenerJson("api/reuniones.php?accion=personas&id=" + reunion.id).then(({personas}) => {
            const ventana = this.abrirVentana(idioma.texto("reuniones.asistencia"), "div");
            const lista = this.crear("ul", "lista-apartados");
            personas.forEach((persona) => {
                const casilla = this.entrada("checkbox", {checked: persona.asistio});
                casilla.onchange = () => {
                    casilla.disabled = true;
                    this.datos.enviar("corregir_asistencia", {id: reunion.id, usuario: persona.id, asistio: casilla.checked})
                        .catch((error) => {
                            casilla.checked = !casilla.checked;
                            alert(error.message);
                        })
                        .finally(() => {
                            casilla.disabled = false;
                        });
                };
                const etiqueta = this.crear("label", "fila-asistencia");
                etiqueta.append(casilla, this.crear("span", "", persona.nombre));
                const fila = this.crear("li", "");
                fila.appendChild(etiqueta);
                lista.appendChild(fila);
            });
            const acciones = this.crear("div", "acciones-formulario");
            acciones.appendChild(this.boton(idioma.texto("comun.cerrar"), "boton-cancelar", () => {
                this.cerrarVentana();
                this.alCambiar();
            }));
            ventana.append(this.crear("p", "ayuda-reuniones", idioma.texto("reuniones.asistencia_ayuda")), lista, acciones);
        }).catch((error) => alert(error.message));
    }

    // Avisa de los puntos sin tachar y propone moverlos.
    ventanaTerminar(reunion) {
        const ventana = this.abrirVentana(idioma.texto("reuniones.terminar"), "div");
        const pendientes = this.datos.sinTachar();
        const acciones = this.crear("div", "acciones-formulario");
        const terminar = (texto, clase, mover) => acciones.appendChild(this.boton(idioma.texto(texto), clase, (evento) => {
            evento.currentTarget.disabled = true;
            // Primero, lo que quede del acta por guardar.
            this.datos.guardarTextos().then(() => {
                if (this.datos.textosPendientes().length) {
                    throw new Error(idioma.texto("reuniones.acta_sin_guardar"));
                }
                return this.datos.enviar("terminar_reunion", {id: reunion.id, mover});
            }).catch((error) => alert(error.message)).then(() => {
                this.cerrarVentana();
                return this.alCambiar();
            });
        }));
        if (pendientes.length) {
            ventana.appendChild(this.crear("p", "", idioma.texto("reuniones.quedan_puntos", {n: pendientes.length})));
            const lista = this.crear("ul", "");
            pendientes.forEach((punto) => lista.appendChild(this.crear("li", "", punto.titulo)));
            ventana.appendChild(lista);
            terminar("reuniones.terminar_moviendo", "boton-crear", true);
            terminar("reuniones.terminar_sin_mover", "boton-cancelar", false);
        } else {
            ventana.appendChild(this.crear("p", "", idioma.texto("reuniones.confirmar_terminar")));
            terminar("reuniones.terminar", "boton-crear", true);
        }
        acciones.appendChild(this.boton(idioma.texto("comun.cancelar"), "boton-cancelar", () => this.cerrarVentana()));
        ventana.appendChild(acciones);
    }

    // E-64: «¿Irás?» y quién ha avisado. Pulsar otra vez lo elegido lo quita.
    crearAsistencia(reunion) {
        const {asistencia} = this.datos;
        const bloque = this.crear("div", "asistencia-reunion");
        const propia = asistencia.find((aviso) => aviso.propio)?.ira;
        bloque.appendChild(this.crearSelector(idioma.texto("reuniones.iras"), [
            [true, idioma.texto("reuniones.voy"), "opcion-si"],
            [false, idioma.texto("reuniones.no_voy"), "opcion-no"]
        ], propia, (ira, boton) => {
            boton.disabled = true;
            // Volver a pulsar lo elegido lo quita.
            this.datos.enviar("avisar_asistencia", {id: reunion.id, ira: propia === ira ? null : ira})
                .then(() => this.alCambiar())
                .catch((error) => {
                    boton.disabled = false;
                    alert(error.message);
                });
        }));
        const nombres = (ira) => asistencia.filter((aviso) => aviso.ira === ira).map((aviso) => aviso.nombre);
        bloque.append(this.lineaNombres("van", nombres(true)), this.lineaNombres("no_van", nombres(false)));
        return bloque;
    }

    // E-64: las respuestas de los demás y la propia, que se cambia hasta que empieza la reunión.
    crearRespuestas(punto) {
        const bloque = this.crear("div", "respuestas-punto");
        bloque.appendChild(this.crear("h4", "nombre-apartado", idioma.texto("reuniones.respuestas")));
        const ajenas = punto.respuestas.filter((respuesta) => !punto.puede_responder || !respuesta.propia);
        ajenas.forEach((respuesta) => {
            const fila = this.crear("div", "respuesta-punto");
            fila.append(this.crear("strong", "", respuesta.nombre), this.crear("p", "explicacion-punto", respuesta.texto));
            bloque.appendChild(fila);
        });
        if (!ajenas.length) {
            bloque.appendChild(this.crear("p", "sin-puntos", idioma.texto("reuniones.sin_respuestas")));
        }
        // E-72: quién está respondiendo ahora.
        const respondiendo = this.crear("p", "pie-punto escribiendo-acta");
        this.datos.alResponder = () => {
            const nombres = [...new Set(this.datos.responden.get(punto.id)?.values() || [])];
            respondiendo.hidden = !nombres.length;
            respondiendo.textContent = nombres.length
                ? idioma.texto("reuniones.respondiendo", {n: nombres.length, nombres: nombres.join(", ")}) : "";
        };
        this.datos.alResponder();
        bloque.appendChild(respondiendo);
        if (punto.puede_responder) {
            const formulario = this.crear("form", "formulario-respuesta");
            const propia = punto.respuestas.find((respuesta) => respuesta.propia)?.texto || "";
            const etiqueta = this.crear("label", "nombre-apartado", idioma.texto("reuniones.tu_respuesta"));
            const texto = this.entrada("textarea", {rows: 3, maxLength: 2000, value: propia, id: "respuesta-propia"});
            etiqueta.htmlFor = texto.id;
            const guardar = this.crear("button", "boton boton-crear", idioma.texto("comun.guardar"));
            guardar.type = "submit";
            const botones = this.crear("div", "botones-reunion");
            const enviar = (valor) => {
                guardar.disabled = true;
                this.datos.enviar("responder_punto", {id: punto.id, texto: valor})
                    .then(() => {
                        this.datos.estoyRespondiendo(punto.id, false);
                        document.activeElement?.blur();
                        return this.alCambiar();
                    })
                    .catch((error) => {
                        guardar.disabled = false;
                        alert(error.message);
                    });
            };
            botones.appendChild(guardar);
            if (propia) {
                botones.appendChild(this.boton(idioma.texto("reuniones.quitar_respuesta"), "boton-cancelar", () => enviar("")));
            }
            // Sin cambios no hay nada que guardar.
            const actualizar = () => {
                guardar.disabled = texto.value.trim() === propia;
            };
            // Si otra persona cambia algo mientras se escribe, esta parte no se repinta.
            bloque.sinGuardar = () => !guardar.disabled;
            texto.oninput = () => {
                actualizar();
                this.datos.estoyRespondiendo(punto.id, !guardar.disabled);
            };
            actualizar();
            formulario.append(etiqueta, texto, botones);
            formulario.onsubmit = (evento) => {
                evento.preventDefault();
                enviar(texto.value);
            };
            bloque.appendChild(formulario);
        }
        return bloque;
    }

    // ---------- Acciones ----------

    confirmarYEnviar(pregunta, accion, datos, despues) {
        if (!confirm(pregunta)) {
            return;
        }
        this.datos.enviar(accion, datos).then(despues).catch((error) => alert(error.message));
    }

    anular(reunion) {
        this.confirmarYEnviar(idioma.texto("reuniones.confirmar_anular", {fecha: this.fechaReunion(reunion)}),
            "anular_reunion", {id: reunion.id}, () => {
                this.datos.idReunion = null;
                return this.alCambiar();
            });
    }

    borrarPunto(punto) {
        this.confirmarYEnviar(idioma.texto("reuniones.confirmar_borrar_punto", {titulo: punto.titulo}),
            "borrar_punto", {id: punto.id}, () => (this.alBorrarPunto || this.alCambiar)());
    }

    // ---------- Formularios ----------

    // Ventana común de la aplicación. Devuelve el contenido, para rellenarlo.
    abrirVentana(titulo, etiqueta = "form") {
        const contenedor = document.querySelector("#contenedor-formulario");
        const cuerpo = this.crear(etiqueta, "formulario vista-superficie vista-formulario formulario-reuniones");
        contenedor.replaceChildren(this.utilidades.crearCabeceraModal(titulo), cuerpo);
        document.querySelector("#modal-formulario").hidden = false;
        document.body.classList.add("modal-abierto");
        return cuerpo;
    }

    cerrarVentana() {
        document.querySelector("#modal-formulario").hidden = true;
        document.querySelector("#contenedor-formulario").replaceChildren();
        document.body.classList.remove("modal-abierto");
    }

    // Añade un campo con su etiqueta y devuelve el control.
    campo(formulario, texto, control, valor, ancho = false) {
        const grupo = this.crear("div", "campo" + (ancho ? " campo-ancho" : ""));
        const etiqueta = this.crear("label", "", texto);
        control.id = "reuniones-campo-" + formulario.querySelectorAll(".campo").length;
        etiqueta.htmlFor = control.id;
        if (control.type === "checkbox") {
            control.checked = Boolean(valor);
        } else {
            control.value = valor ?? "";
        }
        grupo.append(etiqueta, control);
        formulario.appendChild(grupo);
        return control;
    }

    entrada(tipo, atributos = {}) {
        const control = document.createElement(tipo === "textarea" ? "textarea" : "input");
        if (tipo !== "textarea") {
            control.type = tipo;
        }
        return Object.assign(control, atributos);
    }

    // opciones: [[valor, texto], …]
    selector(opciones) {
        const control = document.createElement("select");
        control.append(...opciones.map(([valor, texto]) => new Option(texto, valor)));
        return control;
    }

    // Botones y envío. Mientras se guarda no se puede pulsar otra vez.
    alGuardar(formulario, enviar, despues, cancelar = () => this.cerrarVentana()) {
        const guardar = this.crear("button", "boton boton-crear", idioma.texto("comun.guardar"));
        guardar.type = "submit";
        const acciones = this.crear("div", "acciones-formulario");
        acciones.append(guardar, this.boton(idioma.texto("comun.cancelar"), "boton-cancelar", cancelar));
        formulario.appendChild(acciones);
        this.utilidades.avisoObligatorios(formulario);
        formulario.onsubmit = (evento) => {
            evento.preventDefault();
            guardar.disabled = true;
            enviar().then(despues).catch((error) => {
                guardar.disabled = false;
                alert(error.message);
            });
        };
    }

    // E-73: una reunión nueva empieza con el día, la hora y el lugar habituales. Desde el calendario,
    // dia es el que esté marcado y alCrear, qué hacer después de guardar.
    crearReunion({dia = null, alCrear = null} = {}) {
        return this.datos.propuesta(dia)
            .then((propuesta) => this.formularioReunion(null, {propuesta, alCrear}))
            .catch((error) => alert(error.message));
    }

    formularioReunion(reunion, {propuesta = null, alCrear = null} = {}) {
        const formulario = this.abrirVentana(idioma.texto(reunion ? "reuniones.editar_reunion" : "reuniones.crear_reunion"));
        const fecha = this.campo(formulario, idioma.texto("reuniones.fecha_hora"),
            this.entrada("datetime-local", {required: true}), reunion ? reunion.fecha.substring(0, 16).replace(" ", "T") : propuesta.fecha);
        const lugar = this.campo(formulario, idioma.texto("reuniones.lugar"), this.entrada("text", {maxLength: 150}), reunion ? reunion.lugar : propuesta.lugar);
        if (propuesta?.hay_espera) {
            formulario.appendChild(this.crear("p", "ayuda-reuniones", idioma.texto("reuniones.entran_en_espera")));
        }
        this.alGuardar(formulario, () => this.datos.enviar("guardar_reunion", {
            id: reunion?.id, fecha: fecha.value, lugar: lugar.value
        }), ({id}) => {
            this.cerrarVentana();
            if (alCrear) {
                return alCrear();
            }
            this.datos.idReunion = id;
            return this.alCambiar();
        });
        fecha.focus();
    }

    formularioPunto(punto) {
        const formulario = this.abrirVentana(idioma.texto(punto ? "reuniones.editar_punto" : "reuniones.nuevo_punto"));
        const titulo = this.campo(formulario, idioma.texto("reuniones.titulo_punto"),
            this.entrada("text", {required: true, maxLength: 150}), punto?.titulo, true);
        const explicacion = this.campo(formulario, idioma.texto("reuniones.explicacion"),
            this.entrada("textarea", {rows: 5, maxLength: 5000}), punto?.explicacion, true);
        const apartado = this.campo(formulario, idioma.texto("reuniones.apartado"), this.selector([
            ["", idioma.texto("reuniones.sin_apartado")],
            ...this.datos.apartados.map((opcion) => [opcion.id, opcion.nombre])
        ]), punto?.apartado);
        // Con alguna reunión creada se elige en cuál entra; si no, se queda en espera.
        const abiertas = this.datos.abiertas();
        // En la reunión en curso los puntos no se sacan desde aquí: se mueven.
        const enCurso = Boolean(punto) && this.datos.enCurso() && punto.reunion === this.datos.reunion.id;
        const destino = abiertas.length && !enCurso ? this.campo(formulario, idioma.texto("reuniones.para"), this.selector([
            ...abiertas.map((reunion) => [reunion.id, this.fechaCorta(reunion)]),
            ["", idioma.texto("reuniones.dejar_en_espera")]
        ]), punto ? punto.reunion : (abiertas.find((reunion) => reunion.id === this.datos.reunion?.id) || abiertas[0]).id) : null;
        const pedagogico = this.utilidades.tienePermiso("reuniones.ver_pedagogicos")
            ? this.campo(formulario, idioma.texto("reuniones.es_pedagogico"), this.entrada("checkbox"), punto?.pedagogico, true)
            : null;
        // Si otra persona lo ha cambiado a la vez, se enseña lo suyo encima. Guardar otra vez deja lo propio.
        let revision = punto?.revision;
        const alConflicto = (error) => {
            if (error.actual) {
                revision = error.actual.revision;
                formulario.querySelector(".conflicto-acta")?.remove();
                const aviso = this.crear("div", "conflicto-acta");
                aviso.append(this.crear("strong", "", idioma.texto("reuniones.conflicto_punto")),
                    this.crear("p", "explicacion-punto respuesta-punto",
                        [error.actual.titulo, error.actual.explicacion].filter(Boolean).join("\n")));
                formulario.prepend(aviso);
            }
            throw error;
        };
        this.alGuardar(formulario, () => this.datos.enviar("guardar_punto", {
            id: punto?.id,
            revision,
            titulo: titulo.value,
            explicacion: explicacion.value,
            apartado: apartado.value,
            reunion: enCurso ? punto.reunion : destino?.value,
            pedagogico: Boolean(pedagogico?.checked)
        }).catch(alConflicto), ({id}) => {
            this.idPunto = id;
            this.cerrarVentana();
            return this.alCambiar();
        });
        titulo.focus();
    }

    // Lista de apartados: crear, cambiar, ordenar los predeterminados y borrar. Cada cambio se
    // guarda solo; al cerrar la ventana la pantalla ya está al día.
    ventanaApartados() {
        const ventana = this.abrirVentana(idioma.texto("reuniones.apartados"), "div");
        const recargar = () => Promise.resolve(this.alCambiar()).then(() => this.datos.cargarReunion())
            .then(() => this.ventanaApartados());
        const enviar = (accion, datos) => this.datos.enviar(accion, datos).then(recargar)
            .catch((error) => alert(error.message));
        ventana.appendChild(this.crear("p", "ayuda-reuniones", idioma.texto("reuniones.apartados_ayuda")));
        const predeterminados = this.datos.predeterminados();
        const lista = this.crear("ul", "lista-apartados");
        this.datos.apartados.forEach((apartado) => {
            const fila = this.crear("li", "fila-apartado");
            const textos = this.crear("div", "textos-apartado");
            textos.appendChild(this.crear("strong", "", apartado.nombre));
            const comision = this.datos.comisiones.find((opcion) => opcion.codigo === apartado.comision)?.nombre;
            const detalle = [
                comision && idioma.texto("reuniones.de_comision", {nombre: comision}),
                apartado.reunion !== null && idioma.texto("reuniones.solo_esta")
            ].filter(Boolean).join(" · ");
            if (detalle) {
                textos.appendChild(this.crear("span", "pie-punto", detalle));
            }
            fila.appendChild(textos);
            const indice = predeterminados.indexOf(apartado);
            if (indice !== -1) {
                [["subir", -1], ["bajar", 1]].forEach(([icono, salto]) => {
                    const mover = iconos.ponerEn(this.boton("", "boton-cancelar boton-icono-reuniones", () => {
                        const ids = predeterminados.map((otro) => otro.id);
                        [ids[indice], ids[indice + salto]] = [ids[indice + salto], ids[indice]];
                        enviar("ordenar_apartados", {ids});
                    }), icono);
                    mover.setAttribute("aria-label", idioma.texto("configuracion." + icono, {nombre: apartado.nombre}));
                    mover.disabled = !predeterminados[indice + salto];
                    fila.appendChild(mover);
                });
            }
            if (apartado.reunion === null || this.datos.abierta()) {
                const editar = iconos.ponerEn(this.boton("", "boton-editar boton-icono-reuniones",
                    () => this.formularioApartado(apartado)), "editar");
                editar.setAttribute("aria-label", idioma.texto("reuniones.editar_a", {nombre: apartado.nombre}));
                const borrar = iconos.ponerEn(this.boton("", "boton-borrar boton-icono-reuniones", () =>
                    this.confirmarYEnviar(idioma.texto("reuniones.confirmar_borrar_apartado", {nombre: apartado.nombre}),
                        "borrar_apartado", {id: apartado.id}, recargar)), "cerrar");
                borrar.setAttribute("aria-label", idioma.texto("reuniones.borrar_a", {nombre: apartado.nombre}));
                fila.append(editar, borrar);
            }
            lista.appendChild(fila);
        });
        const acciones = this.crear("div", "acciones-formulario");
        acciones.append(
            this.boton(idioma.texto("reuniones.nuevo_apartado"), "boton-crear", () => this.formularioApartado(null)),
            this.boton(idioma.texto("comun.cerrar"), "boton-cancelar", () => this.cerrarVentana())
        );
        ventana.append(lista, acciones);
    }

    // Al terminar vuelve a la lista de apartados.
    formularioApartado(apartado) {
        const formulario = this.abrirVentana(idioma.texto(apartado ? "reuniones.editar_apartado" : "reuniones.nuevo_apartado"));
        const nombre = this.campo(formulario, idioma.texto("reuniones.nombre_apartado"),
            this.entrada("text", {required: true, maxLength: 100}), apartado?.nombre);
        const comisiones = this.datos.comisiones.map((comision) => [comision.codigo, comision.nombre]);
        // Una comisión desactivada no está en la lista: se mantiene hasta que se elija otra.
        if (apartado?.comision && !comisiones.some(([codigo]) => codigo === apartado.comision)) {
            comisiones.push([apartado.comision, apartado.comision]);
        }
        const comision = this.campo(formulario, idioma.texto("reuniones.comision"),
            this.selector([["", idioma.texto("configuracion.sin_comision")], ...comisiones]), apartado?.comision);
        const alcance = !apartado && this.datos.abierta()
            ? this.campo(formulario, idioma.texto("reuniones.donde_sale"), this.selector([
                ["", idioma.texto("reuniones.en_todas")],
                [this.datos.reunion.id, idioma.texto("reuniones.solo_en", {fecha: this.fechaCorta(this.datos.reunion)})]
            ]), "")
            : null;
        this.alGuardar(formulario, () => this.datos.enviar("guardar_apartado", {
            id: apartado?.id, nombre: nombre.value, comision: comision.value, reunion: alcance?.value
        }), () => Promise.resolve(this.alCambiar()).then(() => this.datos.cargarReunion())
            .then(() => this.ventanaApartados()), () => this.ventanaApartados());
        nombre.focus();
    }
}
