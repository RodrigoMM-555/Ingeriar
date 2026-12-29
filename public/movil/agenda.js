// E-48: pantallas de la Agenda en la interfaz móvil: lista de próximos eventos (o el mes en
// cuadrícula), ficha del evento, «Responder» del tutor y «Asistencia» del monitor. Solo
// dibuja: pide y calcula con la capa de datos (IngeriarDatosEventos e IngeriarDatosAsistencia),
// la misma que usa el calendario de escritorio. Lo que se ve depende de los permisos, y el
// servidor los vuelve a comprobar en cada petición.
class IngeriarMovilAgenda {
    constructor({movil, utilidades, datosEventos, datosAsistencia, formularioEventos}) {
        this.movil = movil;
        this.utilidades = utilidades;
        this.datosEventos = datosEventos;
        this.datosAsistencia = datosAsistencia;
        // E-96: (mes) → selector y botón de exportar ese mes o su trimestre (codigo.js).
        this.crearExportacion = null;
        // {crear(fecha), editar(evento)}: abre el formulario de eventos de siempre (codigo.js).
        this.formularioEventos = formularioEventos;
        // La Agenda empieza en el mes (todos sus eventos debajo); «Próximos» es la otra opción,
        // para ver lo que viene aunque caiga en el mes siguiente. La elección se recuerda
        // mientras la página siga abierta.
        this.modo = "mes";
        this.mes = new Date();
        this.mes.setDate(1);
        // Día marcado en el mes (null: ninguno, se ven todos los eventos del mes).
        this.diaElegido = null;
    }

    puedeGestionar() {
        return this.utilidades.tienePermiso("eventos.gestionar");
    }

    puedeVerAsistencia() {
        return this.utilidades.tienePermiso("asistencia.ver_todas");
    }

    nombreTipo(tipo) {
        try {
            return JSON.parse(document.documentElement.dataset.nombresTiposEvento || "{}")[tipo] || tipo;
        } catch (error) {
            return tipo;
        }
    }

    filaEvento(evento) {
        return this.movil.fila(
            evento.nombre || idioma.texto("calendario.evento_sin_nombre"),
            this.movil.fechaEvento(evento) + (evento.lugar ? " · " + evento.lugar : ""),
            () => this.abrirEvento(evento.id),
            "fila-evento-movil " + this.utilidades.claseTipoEvento(evento.tipo)
        );
    }

    // ---------- Agenda ----------

    pintarAgenda(zona) {
        const cabecera = this.movil.crear("div", "cabecera-agenda-movil");
        cabecera.appendChild(this.movil.opciones([
            ["mes", idioma.texto("movil.mes")],
            ["proximos", idioma.texto("movil.proximos")]
        ], this.modo, (modo) => {
            this.modo = modo;
            pintarContenido();
        }));
        if (this.puedeGestionar()) {
            cabecera.appendChild(this.movil.boton(idioma.texto("calendario.nuevo_evento"), "boton-crear",
                () => this.formularioEventos.crear(this.modo === "mes" ? this.diaElegido : null)));
        }
        const contenido = this.movil.crear("div", "contenido-agenda-movil");
        zona.append(cabecera, contenido);
        const pintarContenido = () => {
            contenido.replaceChildren();
            if (this.modo === "mes") {
                this.pintarMes(contenido);
            } else {
                this.pintarLista(contenido);
            }
        };
        this.datosEventos.cargar()
            .then(pintarContenido)
            .catch((error) => this.movil.mensaje(contenido, error.message, "aviso-error"));
    }

    // Próximos eventos agrupados por día (uno ya empezado va en hoy).
    pintarLista(zona) {
        const grupos = IngeriarDatosEventos.agruparPorDia(this.datosEventos.proximos());
        if (!grupos.length) {
            this.movil.mensaje(zona, idioma.texto("movil.sin_proximos"));
            return;
        }
        const hoy = IngeriarDatosEventos.formatearFecha(new Date());
        grupos.forEach((grupo) => {
            const dia = idioma.fecha(new Date(grupo.fecha + "T00:00:00"), {weekday: "long", day: "numeric", month: "long"});
            zona.appendChild(this.movil.titulo(grupo.fecha === hoy ? idioma.texto("movil.hoy", {dia}) : dia));
            grupo.eventos.forEach((evento) => zona.appendChild(this.filaEvento(evento)));
        });
    }

    // Mes en cuadrícula: cada día es un botón con puntos de color por evento. Debajo, todos
    // los eventos del mes; al tocar un día, solo los suyos, y al tocarlo otra vez se
    // desmarca y vuelven todos (como en el calendario de escritorio).
    pintarMes(zona) {
        const cabecera = this.movil.crear("div", "cabecera-mes-movil");
        const cambiarMes = (salto) => {
            this.mes = new Date(this.mes.getFullYear(), this.mes.getMonth() + salto, 1);
            this.utilidades.deslizar(salto, () => [...zona.querySelectorAll(".nombre-mes-movil, .rejilla-mes-movil")], () => {
                zona.replaceChildren();
                this.pintarMes(zona);
            });
            zona.querySelectorAll(".boton-mes-movil")[salto < 0 ? 0 : 1].focus({preventScroll: true});
        };
        const anterior = iconos.ponerEn(this.movil.boton("", "boton-cancelar boton-mes-movil", () => cambiarMes(-1)), "anterior");
        anterior.setAttribute("aria-label", idioma.texto("movil.mes_anterior"));
        const siguiente = iconos.ponerEn(this.movil.boton("", "boton-cancelar boton-mes-movil", () => cambiarMes(1)), "siguiente");
        siguiente.setAttribute("aria-label", idioma.texto("movil.mes_siguiente"));
        const nombreMes = this.movil.crear("h2", "nombre-mes-movil",
            idioma.fecha(this.mes, {month: "long", year: "numeric"}));
        cabecera.append(anterior, nombreMes, siguiente);
        zona.appendChild(cabecera);

        const rejilla = this.movil.crear("div", "rejilla-mes-movil");
        // Lunes primero, con los nombres cortos del idioma.
        for (let dia = 0; dia < 7; dia++) {
            const nombre = idioma.fecha(new Date(2024, 0, 1 + dia), {weekday: "narrow"});
            const cabeza = this.movil.crear("span", "dia-semana-movil", nombre);
            cabeza.setAttribute("aria-hidden", "true");
            rejilla.appendChild(cabeza);
        }
        const año = this.mes.getFullYear();
        const mes = this.mes.getMonth();
        const huecos = (new Date(año, mes, 1).getDay() + 6) % 7;
        for (let hueco = 0; hueco < huecos; hueco++) {
            rejilla.appendChild(this.movil.crear("span", "dia-vacio-movil"));
        }
        const hoy = IngeriarDatosEventos.formatearFecha(new Date());
        const lista = this.movil.crear("div", "eventos-dia-movil");
        const elegir = (fecha) => {
            this.diaElegido = this.diaElegido === fecha ? null : fecha;
            rejilla.querySelectorAll(".dia-movil").forEach((otro) => {
                otro.setAttribute("aria-pressed", String(otro.dataset.fecha === this.diaElegido));
            });
            this.pintarEventosMes(lista);
        };
        const diasMes = new Date(año, mes + 1, 0).getDate();
        for (let numero = 1; numero <= diasMes; numero++) {
            const fecha = IngeriarDatosEventos.formatearFecha(new Date(año, mes, numero));
            const eventos = this.datosEventos.delDia(fecha);
            const boton = this.movil.crear("button", "dia-movil" + (fecha === hoy ? " dia-hoy-movil" : ""));
            boton.type = "button";
            boton.dataset.fecha = fecha;
            boton.setAttribute("aria-pressed", String(fecha === this.diaElegido));
            boton.setAttribute("aria-label", idioma.texto("movil.dia_con_eventos", {
                dia: idioma.fecha(new Date(fecha + "T00:00:00"), {weekday: "long", day: "numeric", month: "long"}),
                n: eventos.length
            }));
            boton.appendChild(this.movil.crear("span", "numero-dia-movil", String(numero)));
            const puntos = this.movil.crear("span", "puntos-dia-movil");
            puntos.setAttribute("aria-hidden", "true");
            eventos.slice(0, 3).forEach((evento) => {
                puntos.appendChild(this.movil.crear("span", "punto-evento-movil " + this.utilidades.claseTipoEvento(evento.tipo)));
            });
            boton.appendChild(puntos);
            boton.addEventListener("click", () => elegir(fecha));
            rejilla.appendChild(boton);
        }
        // Siempre seis semanas, para que la lista de debajo no salte al cambiar de mes (E-74).
        for (let hueco = huecos + diasMes; hueco < 42; hueco++) {
            rejilla.appendChild(this.movil.crear("span", "dia-vacio-movil"));
        }
        this.utilidades.alPasarDedo(rejilla, cambiarMes);
        zona.appendChild(rejilla);
        if (this.crearExportacion) {
            const exportacion = this.movil.crear("div", "exportacion-agenda-movil");
            exportacion.appendChild(this.crearExportacion(this.mes));
            zona.appendChild(exportacion);
        }
        zona.appendChild(lista);
        // Al cambiar de mes, el día marcado (si era de otro mes) se olvida.
        if (this.diaElegido && !this.diaElegido.startsWith(IngeriarDatosEventos.formatearFecha(this.mes).substring(0, 7))) {
            this.diaElegido = null;
        }
        this.pintarEventosMes(lista);
    }

    // Debajo de la cuadrícula: los eventos del día marcado o, sin día, los de todo el mes
    // agrupados por día (uno que empezó el mes anterior va en el día 1).
    pintarEventosMes(zona) {
        zona.replaceChildren();
        const dia = (fecha) => idioma.fecha(new Date(fecha + "T00:00:00"), {weekday: "long", day: "numeric", month: "long"});
        if (this.diaElegido) {
            zona.appendChild(this.movil.titulo(dia(this.diaElegido)));
            zona.appendChild(this.movil.crear("p", "detalle-fila-movil ayuda-mes-movil", idioma.texto("movil.ayuda_desmarcar")));
            const eventos = this.datosEventos.delDia(this.diaElegido);
            if (!eventos.length) {
                this.movil.mensaje(zona, idioma.texto("calendario.sin_eventos_dia"));
            }
            eventos.forEach((evento) => zona.appendChild(this.filaEvento(evento)));
            return;
        }
        const eventos = this.datosEventos.delMes(this.mes);
        zona.appendChild(this.movil.crear("p", "detalle-fila-movil ayuda-mes-movil",
            idioma.texto("movil.eventos_mes", {n: eventos.length})));
        if (!eventos.length) {
            this.movil.mensaje(zona, idioma.texto("calendario.sin_eventos_mes"));
        }
        IngeriarDatosEventos.agruparPorDia(eventos, this.mes).forEach((grupo) => {
            zona.appendChild(this.movil.titulo(dia(grupo.fecha)));
            grupo.eventos.forEach((evento) => zona.appendChild(this.filaEvento(evento)));
        });
    }

    // ---------- Evento ----------

    // Las pantallas del evento lo buscan por su número cada vez que se pintan: al volver con
    // Atrás o tras editarlo se ve lo último (o un aviso si se ha borrado).
    conEvento(zona, id, pintar) {
        this.datosEventos.cargar()
            .then(() => {
                const evento = this.datosEventos.buscar(id);
                if (!evento) {
                    this.movil.mensaje(zona, idioma.texto("dashboard.evento_no_encontrado"), "aviso-error");
                    return;
                }
                pintar(evento);
            })
            .catch((error) => this.movil.mensaje(zona, error.message, "aviso-error"));
    }

    abrirEvento(id) {
        // E-63: las reuniones salen en la agenda, pero no son eventos.
        const reunion = this.datosEventos.buscarReunion(id);
        if (reunion) {
            this.movil.reuniones.abrir(reunion.reunion);
            return;
        }
        const evento = this.datosEventos.buscar(id);
        this.movil.abrir({
            titulo: evento?.nombre || idioma.texto("calendario.evento"),
            pintar: (zona) => this.conEvento(zona, id, (actual) => this.pintarEvento(zona, actual))
        });
    }

    pintarEvento(zona, evento) {
        const cabecera = this.movil.crear("div", "cabecera-evento-movil " + this.utilidades.claseTipoEvento(evento.tipo));
        cabecera.append(
            this.movil.crear("span", "tipo-evento-movil", this.nombreTipo(evento.tipo)),
            this.movil.crear("h2", "nombre-evento-movil", evento.nombre || idioma.texto("calendario.evento_sin_nombre"))
        );
        zona.appendChild(cabecera);

        // Acciones según los permisos: el tutor responde; el monitor ve la asistencia y edita.
        const acciones = this.movil.crear("div", "acciones-evento-movil");
        if (this.movil.esFamilia()) {
            // E-93: fuera de plazo solo se puede consultar.
            const soloVer = evento.respuestas_abiertas === false;
            acciones.appendChild(this.movil.boton(
                idioma.texto(soloVer ? "calendario.ver_asistencia" : "movil.responder"),
                soloVer ? "boton-cancelar" : "boton-crear",
                () => this.abrirResponder(evento.id)));
        }
        if (this.puedeVerAsistencia()) {
            acciones.appendChild(this.movil.boton(idioma.texto("calendario.asistencia_panel"), "boton-crear",
                () => this.abrirAsistencia(evento.id)));
        }
        if (this.puedeGestionar()) {
            acciones.appendChild(this.movil.boton(idioma.texto("comun.editar"), "boton-editar",
                () => this.formularioEventos.editar(evento)));
        }
        if (acciones.childElementCount) {
            zona.appendChild(acciones);
        }
        zona.appendChild(this.crearDatosEvento(evento));
    }

    // Datos del evento en una lista de nombre y valor (los nombres son los de los campos).
    crearDatosEvento(evento) {
        const lugar = [evento.lugar, evento.municipio, evento.provincia].filter(Boolean).join(", ");
        const lista = this.movil.crear("dl", "datos-evento-movil vista-superficie");
        [
            [idioma.texto("movil.cuando"), this.movil.fechaHora(evento.fecha_inicio) + " – " + this.movil.fechaHora(evento.fecha_fin)],
            [this.utilidades.nombreCampo("lugar"), lugar],
            [idioma.texto("formulario.secciones_convocadas"), evento.convocatorias?.length
                ? evento.convocatorias.map((codigo) => this.movil.nombreSeccion(codigo)).join(", ")
                : idioma.texto("formulario.todas")],
            [this.utilidades.nombreCampo("responsable_nombre"), evento.responsable_nombre],
            [idioma.texto("asistencia.circular"), idioma.texto(evento.circular ? "movil.circular_si" : "movil.circular_no")]
        ].forEach(([nombre, valor]) => {
            const dato = this.movil.crear("dd", null, valor || idioma.texto("comun.sin_indicar"));
            // E-19: el lugar abre el mapa.
            if (valor && valor === lugar) {
                dato.replaceChildren(this.enlaceMapa(lugar));
            }
            lista.append(this.movil.crear("dt", null, nombre), dato);
        });
        return lista;
    }

    enlaceMapa(lugar) {
        const enlace = this.movil.crear("a", "enlace-mapa-movil", lugar);
        enlace.href = IngeriarPwa.urlMapa(lugar);
        enlace.target = "_blank";
        enlace.rel = "noopener";
        enlace.setAttribute("aria-label", idioma.texto("pwa.ver_mapa", {lugar}));
        return enlace;
    }

    // ---------- Responder (tutor y comité) ----------

    abrirResponder(id) {
        this.movil.abrir({
            titulo: idioma.texto("movil.responder"),
            pintar: (zona) => this.conEvento(zona, id, (evento) => this.pintarResponder(zona, evento))
        });
    }

    pintarResponder(zona, evento) {
        zona.appendChild(this.movil.crear("h2", "nombre-evento-movil", evento.nombre));
        zona.appendChild(this.movil.crear("p", "detalle-fila-movil", this.movil.fechaEvento(evento)));
        const lista = this.movil.crear("div", "lista-movil");
        zona.appendChild(lista);
        this.datosEventos.asistenciaTutor(evento.id)
            .then((asistencias) => {
                const plazo = IngeriarDatosEventos.plazo(asistencias, evento);
                if (plazo.aviso) {
                    const aviso = this.movil.crear("p", "aviso-asistencia" + (plazo.abierto ? " aviso-plazo" : ""),
                        idioma.texto("asistencia." + plazo.aviso, {fecha: plazo.fecha ? this.movil.fechaHora(plazo.fecha) : ""}));
                    lista.before(aviso);
                }
                if (!asistencias.length) {
                    this.movil.mensaje(lista, idioma.texto("movil.sin_educandos_evento"));
                }
                const conAusencia = Boolean(asistencias[0]?.ausencia_disponible);
                asistencias.forEach((asistencia) => {
                    const tarjeta = this.movil.crear("article", "tarjeta-movil vista-superficie");
                    const pintar = () => this.pintarTarjetaTutor(tarjeta, evento, asistencia, plazo, conAusencia, pintar);
                    pintar();
                    lista.appendChild(tarjeta);
                });
            })
            .catch((error) => this.movil.mensaje(lista, error.message, "aviso-error"));
    }

    pintarTarjetaTutor(tarjeta, evento, asistencia, plazo, conAusencia, repintar) {
        tarjeta.replaceChildren();
        const nombre = asistencia.nombre + " " + asistencia.apellidos;
        const cabecera = this.movil.crear("div", "cabecera-tarjeta-movil");
        cabecera.append(
            this.movil.crear("strong", null, nombre),
            this.movil.crear("span", "detalle-fila-movil", this.movil.nombreSeccion(asistencia.seccion))
        );
        tarjeta.appendChild(cabecera);

        // Asiste / No asiste: dos botones del mismo ancho; el elegido queda marcado.
        const respuesta = this.movil.crear("div", "respuesta-movil");
        respuesta.setAttribute("role", "group");
        respuesta.setAttribute("aria-label", idioma.texto("movil.asistencia_de", {nombre}));
        const estado = this.movil.crear("p", "estado-respuesta-movil");
        [["si", "movil.asiste"], ["no", "movil.no_asiste"]].forEach(([valor, texto]) => {
            const boton = this.movil.boton(idioma.texto(texto), "boton-respuesta-movil respuesta-" + valor, () => {
                if (asistencia.estado === valor) {
                    return;
                }
                respuesta.querySelectorAll("button").forEach((otro) => {
                    otro.disabled = true;
                });
                this.datosEventos.responder(evento.id, asistencia.educando_id, valor)
                    .then(() => {
                        pwa.vibrar();
                        asistencia.estado = valor;
                        if (valor === "no") {
                            // El servidor quita la circular entregada al decir que no asiste.
                            asistencia.archivo_entrega = null;
                        }
                        repintar();
                    })
                    .catch((error) => {
                        respuesta.querySelectorAll("button").forEach((otro) => {
                            otro.disabled = !plazo.abierto;
                        });
                        estado.textContent = error.message;
                        estado.classList.add("aviso-error");
                    });
            });
            boton.setAttribute("aria-pressed", String(asistencia.estado === valor));
            boton.disabled = !plazo.abierto;
            respuesta.appendChild(boton);
        });
        estado.textContent = idioma.texto(asistencia.estado === "si" ? "asistencia.confirmada"
            : asistencia.estado === "no" ? "asistencia.no_asiste" : "asistencia.sin_responder");
        tarjeta.append(respuesta, estado);

        // Circular y autorización de ausencia, solo si asiste.
        if (asistencia.estado === "si") {
            if (evento.circular) {
                tarjeta.appendChild(this.crearDocumentoTutor("circular", evento, asistencia, plazo, repintar));
            }
            if (conAusencia) {
                tarjeta.appendChild(this.crearDocumentoTutor("ausencia", evento, asistencia, plazo, repintar));
            }
        }
    }

    // Un documento del evento para la familia: estado, qué corregir y los botones Descargar
    // (rellena), Ver (la entregada) y Entregar o Sustituir (archivo o foto con la cámara).
    crearDocumentoTutor(tipo, evento, asistencia, plazo, repintar) {
        const {estado, entregada, urlPlantilla, urlEntregada} =
            IngeriarDatosEventos.documentoTutor(tipo, evento, asistencia);
        const bloque = this.movil.crear("div", "documento-movil");
        const cabecera = this.movil.crear("div", "cabecera-documento-movil");
        cabecera.append(
            this.movil.crear("strong", null, idioma.texto("asistencia." + tipo)),
            this.movil.crear("span", "estado-documento-evento" + (estado ? " circular-" + estado : ""),
                estado ? idioma.textoOpcional("documentos.evento_" + estado, "—") : "—")
        );
        bloque.appendChild(cabecera);
        const observaciones = tipo === "circular" ? asistencia.observaciones_circular : asistencia.observaciones_ausencia;
        if (estado === "corregir" && observaciones) {
            bloque.appendChild(this.movil.crear("p", "observaciones-circular", observaciones));
        }
        const botones = this.movil.crear("div", "botones-documento-movil");
        const enlace = (texto, url, aria) => {
            const a = this.movil.crear("a", "boton boton-cancelar", texto);
            a.href = url;
            a.target = "_blank";
            a.rel = "noopener";
            a.setAttribute("aria-label", aria);
            return a;
        };
        botones.appendChild(enlace(idioma.texto("movil.descargar"), urlPlantilla,
            idioma.texto("asistencia.descargar_rellena_" + tipo)));
        if (entregada) {
            botones.appendChild(enlace(idioma.texto("movil.ver"), urlEntregada,
                idioma.texto("asistencia.ver_entregada_" + tipo)));
        }
        botones.appendChild(this.crearSubida(
            idioma.texto(entregada ? "movil.sustituir" : "movil.entregar"),
            idioma.texto("asistencia." + (entregada ? "sustituir_" : "entregar_") + tipo, {nombre: asistencia.nombre}),
            plazo.abierto,
            (archivo) => this.datosEventos.entregarDocumento(tipo, evento, asistencia, archivo).then(repintar)
        ));
        bloque.appendChild(botones);
        return bloque;
    }

    // Botones para subir un archivo y (E-61) para hacer una foto con la cámara. Devuelve un
    // fragmento: los dos se añaden sueltos a la fila de botones del documento.
    // El servidor comprueba el tipo real, el tamaño y guarda el archivo con nombre aleatorio.
    crearSubida(texto, aria, activo, enviar) {
        const fragmento = document.createDocumentFragment();
        const botones = [];
        const crear = (nombre, archivo, rotuloAria, preparar) => {
            const etiqueta = this.movil.crear("label", "boton boton-crear boton-subir-movil" + (activo ? "" : " desactivado"));
            const rotulo = this.movil.crear("span", null, nombre);
            archivo.className = "entrada-archivo-movil";
            archivo.disabled = !activo;
            archivo.setAttribute("aria-label", rotuloAria);
            archivo.addEventListener("change", () => {
                if (!archivo.files[0]) {
                    return;
                }
                rotulo.textContent = idioma.texto("movil.subiendo");
                // Mientras se envía no se puede usar ninguno de los dos.
                const bloquear = (si) => botones.forEach((boton) => {
                    boton.etiqueta.classList.toggle("cargando", si);
                    boton.archivo.disabled = si;
                });
                const elegido = archivo.files[0];
                bloquear(true);
                preparar(elegido).then(enviar).catch((error) => {
                    alert(error.message);
                    rotulo.textContent = nombre;
                    bloquear(false);
                    archivo.value = "";
                });
            });
            etiqueta.append(rotulo, archivo);
            botones.push({etiqueta, archivo});
            fragmento.appendChild(etiqueta);
            return etiqueta;
        };
        const archivo = document.createElement("input");
        archivo.type = "file";
        archivo.accept = "image/*,.pdf,.jpg,.jpeg,.png,.docx";
        crear(texto, archivo, aria, (elegido) => Promise.resolve(elegido));
        if (IngeriarFoto.disponible) {
            crear(idioma.texto("comun.hacer_foto"), IngeriarFoto.crearEntrada(),
                idioma.texto("comun.hacer_foto_de", {texto: aria}), (foto) => IngeriarFoto.preparar(foto))
                .classList.add("boton-foto-movil");
        }
        return fragmento;
    }

    // ---------- Asistencia (monitor) ----------

    abrirAsistencia(id) {
        this.movil.abrir({
            titulo: idioma.texto("calendario.asistencia_panel"),
            pintar: (zona) => this.conEvento(zona, id, (evento) => this.pintarAsistencia(zona, evento))
        });
    }

    pintarAsistencia(zona, eventoCalendario) {
        zona.appendChild(this.movil.crear("h2", "nombre-evento-movil", eventoCalendario.nombre));
        zona.appendChild(this.movil.crear("p", "detalle-fila-movil", this.movil.fechaEvento(eventoCalendario)));
        const cuerpo = this.movil.crear("div", "cuerpo-asistencia-movil");
        zona.appendChild(cuerpo);
        this.datosAsistencia.cargar(eventoCalendario.id)
            .then((datos) => this.pintarListaAsistencia(cuerpo, datos))
            .catch((error) => this.movil.mensaje(cuerpo, error.message, "aviso-error"));
    }

    // Aviso del plazo de las familias, con las mismas frases que la vista de escritorio.
    textoPlazo(evento, plazo) {
        const conCircular = evento.circular ? "_circular" : "";
        const fechas = {desde: this.movil.fechaHora(plazo.desde), hasta: this.movil.fechaHora(plazo.hasta)};
        if (plazo.desde && new Date(plazo.desde.replace(" ", "T")) > new Date()) {
            return idioma.texto("asistencia.familias_podran" + conCircular, fechas);
        }
        return idioma.texto((plazo.abierto ? "asistencia.familias_pueden" : "asistencia.plazo_termino") + conCircular, fechas);
    }

    pintarListaAsistencia(zona, datos) {
        const evento = datos.evento;
        const permisos = datos.permisos || {};
        const conAusencia = Boolean(datos.ausencia_disponible);
        if (datos.plazo) {
            zona.appendChild(this.movil.crear("p", "aviso-asistencia aviso-plazo-evento", this.textoPlazo(evento, datos.plazo)));
        }
        if (!datos.educandos.length) {
            this.movil.mensaje(zona, idioma.texto("asistencia.sin_convocados"));
            return;
        }

        // Resumen en cifras de lo que se ve (todas o la sección elegida).
        const resumen = this.movil.crear("div", "resumen-asistencia-movil");
        // Botones de sección: «Todas» y las convocadas, en el orden del catálogo.
        const secciones = [...new Set(datos.educandos.map((educando) => educando.seccion))]
            .sort((a, b) => IngeriarDatosEducandos.ordenSeccion(a) - IngeriarDatosEducandos.ordenSeccion(b));
        let seccionElegida = null;
        const buscador = document.createElement("input");
        buscador.type = "search";
        buscador.className = "buscador-movil";
        buscador.placeholder = idioma.texto("movil.buscar_educando");
        buscador.setAttribute("aria-label", idioma.texto("movil.buscar_educando"));
        const lista = this.movil.crear("div", "lista-movil");
        const sinCoincidencias = this.movil.crear("p", "sin-datos", idioma.texto("tabla.sin_coincidencias"));

        // Por sección (orden del catálogo) y, dentro, por apellidos (ya vienen así), como en
        // la vista de escritorio.
        const ordenados = [...datos.educandos].sort((a, b) =>
            IngeriarDatosEducandos.ordenSeccion(a.seccion) - IngeriarDatosEducandos.ordenSeccion(b.seccion));
        const filtrar = () => {
            const texto = buscador.value.trim().toLocaleLowerCase();
            const visibles = ordenados.filter((educando) =>
                (seccionElegida === null || educando.seccion === seccionElegida) &&
                (!texto || (educando.nombre + " " + educando.apellidos).toLocaleLowerCase().includes(texto)));
            this.pintarResumen(resumen, datos.educandos.filter((educando) =>
                seccionElegida === null || educando.seccion === seccionElegida), Boolean(evento.circular));
            lista.replaceChildren();
            visibles.forEach((educando) => {
                const tarjeta = this.movil.crear("article", "tarjeta-movil vista-superficie");
                const pintar = () => this.pintarTarjetaMonitor(tarjeta, evento, educando, permisos, conAusencia, pintar);
                pintar();
                lista.appendChild(tarjeta);
            });
            sinCoincidencias.hidden = visibles.length > 0;
        };
        buscador.addEventListener("input", filtrar);
        const botonesSeccion = secciones.length > 1
            ? this.movil.opcionesSecciones(secciones, null, (codigo) => {
                seccionElegida = codigo;
                filtrar();
            })
            : null;
        zona.append(...[botonesSeccion, resumen, buscador, lista, sinCoincidencias].filter(Boolean));
        filtrar();
    }

    pintarResumen(zona, educandos, conCircular) {
        const cifras = IngeriarDatosAsistencia.resumen(educandos, conCircular);
        zona.replaceChildren();
        [
            ["si", "movil.resumen_asisten"],
            ["no", "movil.resumen_no"],
            ["pendiente", "movil.resumen_pendiente"],
            ...(conCircular ? [["sinCircular", "movil.resumen_sin_circular"]] : [])
        ].forEach(([clave, texto]) => {
            const cifra = this.movil.crear("div", "cifra-movil cifra-" + clave);
            cifra.append(
                this.movil.crear("strong", null, String(cifras[clave])),
                this.movil.crear("span", null, idioma.texto(texto))
            );
            zona.appendChild(cifra);
        });
    }

    pintarTarjetaMonitor(tarjeta, evento, educando, permisos, conAusencia, repintar) {
        tarjeta.replaceChildren();
        const nombre = educando.nombre + " " + educando.apellidos;
        const cabecera = this.movil.crear("div", "cabecera-tarjeta-movil");
        const textos = this.movil.crear("span", "textos-fila-movil");
        textos.append(
            this.movil.crear("strong", null, nombre),
            this.movil.crear("span", "detalle-fila-movil", this.movil.nombreSeccion(educando.seccion))
        );
        const estado = {
            si: "comun.si", no: "comun.no", pendiente: "asistencia.sin_responder"
        }[educando.asistencia] || "asistencia.sin_responder";
        cabecera.append(textos, this.movil.crear("span", "etiqueta-asistencia-movil estado-" + educando.asistencia, idioma.texto(estado)));
        tarjeta.appendChild(cabecera);
        // E-87: corregir la respuesta (y adjuntar la circular) en nombre de la familia.
        if (permisos.corregir) {
            const corregir = this.movil.boton(idioma.texto("asistencia.corregir_titulo"), "boton-cancelar",
                () => this.correccion.abrir(evento, educando, () => this.movil.repintar()));
            corregir.setAttribute("aria-label", idioma.texto("asistencia.corregir_de", {nombre}));
            tarjeta.appendChild(corregir);
        }

        const consulta = "&evento=" + encodeURIComponent(evento.id) + "&educando=" + encodeURIComponent(educando.id);
        if (evento.circular) {
            tarjeta.appendChild(this.crearDocumentoMonitor({
                titulo: idioma.texto("asistencia.circular"),
                nombre: idioma.texto("asistencia.circular_de", {nombre}),
                estado: educando.circular,
                observaciones: educando.observaciones_circular,
                entregada: ["pendiente", "revisado", "corregir"].includes(educando.circular),
                url: "api/archivo.php?tipo=entrega" + consulta,
                permisos,
                revisar: (nuevo, observaciones) => this.datosAsistencia
                    .revisar("revisar_circular", evento.id, educando.id, nuevo, observaciones)
                    .then(() => {
                        educando.circular = nuevo;
                        educando.observaciones_circular = nuevo === "corregir" ? observaciones.trim() : null;
                        repintar();
                    })
            }));
        }
        if (conAusencia && educando.asistencia === "si") {
            tarjeta.appendChild(this.crearDocumentoMonitor({
                titulo: idioma.texto("asistencia.ausencia"),
                nombre: idioma.texto("asistencia.ausencia_de", {nombre}),
                estado: educando.ausencia,
                observaciones: educando.observaciones_ausencia,
                entregada: Boolean(educando.ausencia),
                url: "api/archivo.php?tipo=ausencia" + consulta,
                permisos,
                revisar: (nuevo, observaciones) => this.datosAsistencia
                    .revisar("revisar_ausencia", evento.id, educando.id, nuevo, observaciones)
                    .then(() => {
                        educando.ausencia = nuevo;
                        educando.observaciones_ausencia = nuevo === "corregir" ? observaciones.trim() : null;
                        repintar();
                    })
            }));
        }
    }

    // Documento entregado por la familia: estado y, si se tiene permiso, Ver, Correcta y Corregir.
    crearDocumentoMonitor({titulo, nombre, estado, observaciones, entregada, url, permisos, revisar}) {
        const bloque = this.movil.crear("div", "documento-movil");
        const cabecera = this.movil.crear("div", "cabecera-documento-movil");
        cabecera.append(
            this.movil.crear("strong", null, titulo),
            this.movil.crear("span", "estado-documento-evento" + (estado ? " circular-" + estado : ""),
                estado ? idioma.textoOpcional("documentos.evento_" + estado, "—") : "—")
        );
        bloque.appendChild(cabecera);
        if (estado === "corregir" && observaciones) {
            bloque.appendChild(this.movil.crear("p", "observaciones-circular", observaciones));
        }
        if (!entregada || (!permisos.ver_circulares && !permisos.revisar_circulares)) {
            return bloque;
        }
        const botones = this.movil.crear("div", "botones-documento-movil");
        if (permisos.ver_circulares) {
            const ver = this.movil.crear("a", "boton boton-cancelar", idioma.texto("movil.ver"));
            ver.href = url;
            ver.target = "_blank";
            ver.rel = "noopener";
            ver.setAttribute("aria-label", idioma.texto("asistencia.ver_documento", {documento: nombre}));
            botones.appendChild(ver);
        }
        if (permisos.revisar_circulares) {
            const correcta = this.movil.boton(idioma.texto("movil.correcta"), "boton-crear",
                () => revisar("revisado", "").catch((error) => alert(error.message)));
            correcta.setAttribute("aria-label", idioma.texto("documentos.marcar_correcto", {nombre}));
            correcta.setAttribute("aria-pressed", String(estado === "revisado"));
            const corregir = this.movil.boton(idioma.texto("movil.corregir"), "boton-editar", () => {
                const texto = prompt(idioma.texto("documentos.que_corregir", {nombre}), observaciones || "") || "";
                if (texto.trim() !== "") {
                    revisar("corregir", texto).catch((error) => alert(error.message));
                }
            });
            corregir.setAttribute("aria-label", idioma.texto("documentos.pedir_correccion", {nombre}));
            corregir.setAttribute("aria-pressed", String(estado === "corregir"));
            botones.append(correcta, corregir);
        }
        bloque.appendChild(botones);
        return bloque;
    }
}
