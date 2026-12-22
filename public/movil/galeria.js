// E-48: Galería en la interfaz móvil. E-41: con la misma organización que la de escritorio:
// rondas → ronda (tipos de evento y «Drive») → un tipo (todas sus fotos en franjas, una por
// evento y «Sin evento concreto») o una carpeta del Drive (subcarpetas y fotos). Visor a
// pantalla completa con deslizamiento y, para quien puede (el servidor lo dice en
// «puede_editar» y lo vuelve a comprobar), subir y borrar fotos. Subir una carpeta entera y
// gestionar las carpetas del Drive se hace en el escritorio: el móvil no deja elegir carpetas.
// Pide con la capa de datos (IngeriarDatosGaleria).
class IngeriarMovilGaleria {
    constructor({movil, utilidades, datosGaleria}) {
        this.movil = movil;
        this.utilidades = utilidades;
        this.datosGaleria = datosGaleria;
        this.datos = {puede_editar: false, rondas: []};
    }

    textoFotos(cantidad) {
        return idioma.texto("galeria.fotos", {n: cantidad});
    }

    fecha(valor) {
        return idioma.fecha(String(valor).substring(0, 10), {day: "numeric", month: "short", year: "numeric"});
    }

    cargar() {
        return this.datosGaleria.listar().then((datos) => {
            this.datos = datos;
            return datos;
        });
    }

    // Pinta una pantalla con lo listado: «pintar(zona, datos)»; si falla, el error.
    conDatos(zona, pintar) {
        this.movil.mensaje(zona, idioma.texto("movil.cargando"));
        return this.cargar()
            .then((datos) => {
                zona.replaceChildren();
                pintar(zona, datos);
            })
            .catch((error) => {
                zona.replaceChildren();
                this.movil.mensaje(zona, error.message, "aviso-error");
            });
    }

    botonSubir(zona, inicial) {
        if (this.datos.puede_editar) {
            zona.appendChild(this.movil.boton(idioma.texto("galeria.subir_fotos"), "boton-crear boton-ancho-movil",
                () => this.abrirSubida(inicial)));
        }
    }

    mensajeVacio(zona) {
        this.movil.mensaje(zona, idioma.texto(this.datos.puede_editar ? "galeria.vacia_editor" : "galeria.vacia"));
    }

    // ---------- Rondas ----------

    // Pantalla de la pestaña: una fila por ronda.
    pintarAlbumes(zona) {
        const cuerpo = this.movil.crear("div", "cuerpo-galeria-movil");
        zona.appendChild(cuerpo);
        this.conDatos(cuerpo, (destino, datos) => {
            this.botonSubir(destino, {});
            if (!datos.rondas.length) {
                this.mensajeVacio(destino);
                return;
            }
            const lista = this.movil.crear("div", "lista-movil");
            datos.rondas.forEach((ronda) => {
                lista.appendChild(this.movil.fila(ronda.nombre, this.textoFotos(IngeriarDatosGaleria.contarRonda(ronda)),
                    () => this.abrirRonda(ronda.ano)));
            });
            destino.appendChild(lista);
        });
    }

    abrirRonda(ano) {
        this.movil.abrir({
            titulo: IngeriarDatosGaleria.buscarRonda(this.datos, ano)?.nombre || idioma.texto("movil.galeria"),
            pintar: (zona) => this.conDatos(zona, (destino, datos) => {
                const ronda = IngeriarDatosGaleria.buscarRonda(datos, ano);
                this.botonSubir(destino, {ronda: ano});
                if (!ronda) {
                    this.mensajeVacio(destino);
                    return;
                }
                const lista = this.movil.crear("div", "lista-movil");
                ronda.tipos.forEach((tipo) => {
                    lista.appendChild(this.movil.fila(tipo.nombre,
                        idioma.texto("galeria.eventos", {n: IngeriarDatosGaleria.eventosDeTipo(tipo)}) + " · " +
                        this.textoFotos(IngeriarDatosGaleria.fotosDeTipo(tipo).length),
                        () => this.abrirTipo(ano, tipo.codigo)));
                });
                if (ronda.drive) {
                    lista.appendChild(this.movil.fila(idioma.texto("galeria.drive"),
                        this.textoFotos(IngeriarDatosGaleria.contarCarpeta(ronda.drive)),
                        () => this.abrirCarpeta(ano, null)));
                }
                destino.appendChild(lista);
            })
        });
    }

    // ---------- Un tipo de evento: franjas por evento ----------

    abrirTipo(ano, codigo) {
        const ronda = IngeriarDatosGaleria.buscarRonda(this.datos, ano);
        this.movil.abrir({
            titulo: IngeriarDatosGaleria.buscarTipo(ronda, codigo)?.nombre || idioma.texto("movil.galeria"),
            pintar: (zona) => this.conDatos(zona, (destino, datos) => {
                const tipo = IngeriarDatosGaleria.buscarTipo(IngeriarDatosGaleria.buscarRonda(datos, ano), codigo);
                this.botonSubir(destino, {ronda: ano, tipo: codigo});
                if (!tipo) {
                    this.movil.mensaje(destino, idioma.texto("movil.album_vacio"));
                    return;
                }
                const todas = IngeriarDatosGaleria.fotosDeTipo(tipo);
                let desde = 0;
                tipo.grupos.forEach((grupo) => {
                    // Una franja por evento, como en la de escritorio: nombre y, debajo, fecha y fotos.
                    const separador = this.movil.crear("h3", "separador-galeria-movil");
                    separador.append(
                        this.movil.crear("span", null, grupo.evento ? grupo.evento.nombre : idioma.texto("galeria.sin_evento")),
                        this.movil.crear("small", null,
                            (grupo.evento ? this.fecha(grupo.evento.fecha_inicio) + " · " : "") + this.textoFotos(grupo.fotos.length)));
                    destino.appendChild(separador);
                    destino.appendChild(this.crearRejilla(grupo.fotos, todas, desde));
                    desde += grupo.fotos.length;
                });
            })
        });
    }

    // ---------- El Drive: subcarpetas y fotos ----------

    abrirCarpeta(ano, id) {
        const ronda = IngeriarDatosGaleria.buscarRonda(this.datos, ano);
        const nombre = id === null ? idioma.texto("galeria.drive")
            : IngeriarDatosGaleria.buscarCarpeta(ronda, id)?.nombre || idioma.texto("galeria.drive");
        this.movil.abrir({
            titulo: nombre,
            pintar: (zona) => this.conDatos(zona, (destino, datos) => {
                const carpeta = IngeriarDatosGaleria.buscarCarpeta(IngeriarDatosGaleria.buscarRonda(datos, ano), id);
                this.botonSubir(destino, {ronda: ano, tipo: "drive", carpeta: id ?? 0});
                if (!carpeta || (!carpeta.carpetas.length && !carpeta.fotos.length)) {
                    this.movil.mensaje(destino, idioma.texto("movil.album_vacio"));
                    return;
                }
                if (carpeta.carpetas.length) {
                    const lista = this.movil.crear("div", "lista-movil");
                    carpeta.carpetas.forEach((hija) => {
                        lista.appendChild(this.movil.fila(hija.nombre, this.textoFotos(IngeriarDatosGaleria.contarCarpeta(hija)),
                            () => this.abrirCarpeta(ano, hija.id)));
                    });
                    destino.appendChild(lista);
                }
                if (carpeta.fotos.length) {
                    destino.appendChild(this.crearRejilla(carpeta.fotos, carpeta.fotos, 0));
                }
            })
        });
    }

    // Cuadrícula de fotos; el visor recorre «todas» (las de la pantalla) desde la pulsada.
    crearRejilla(fotos, todas, desde) {
        const rejilla = this.movil.crear("div", "rejilla-fotos-movil");
        fotos.forEach((foto, indice) => {
            const boton = this.movil.crear("button", "foto-movil");
            boton.type = "button";
            boton.setAttribute("aria-label", idioma.texto("galeria.ver_foto", {nombre: foto.nombre}));
            boton.addEventListener("click", () => this.abrirVisor(todas, desde + indice));
            rejilla.appendChild(boton);
            this.utilidades.encolarMiniatura(IngeriarDatosGaleria.urlFoto(foto.id), boton, foto.nombre);
        });
        return rejilla;
    }

    // ---------- Visor ----------

    // A pantalla completa. Se pasa de foto deslizando el dedo (o con las flechas del
    // teclado y los botones ‹ ›); Atrás del móvil, × o Escape lo cierran.
    abrirVisor(fotos, indice) {
        const ultimoFoco = document.activeElement;
        const visor = this.movil.crear("div", "visor-movil");
        visor.setAttribute("role", "dialog");
        visor.setAttribute("aria-modal", "true");
        visor.setAttribute("aria-label", idioma.texto("galeria.visor"));
        visor.tabIndex = -1;

        const barra = this.movil.crear("div", "barra-visor-movil");
        const posicion = this.movil.crear("span", "posicion-visor-movil");
        posicion.setAttribute("aria-live", "polite");
        const cerrar = iconos.ponerEn(this.movil.crear("button", "boton-visor-movil"), "cerrar");
        cerrar.type = "button";
        cerrar.setAttribute("aria-label", idioma.texto("galeria.cerrar_visor"));
        barra.append(posicion, cerrar);

        const marco = this.movil.crear("div", "marco-visor-movil");
        const imagen = document.createElement("img");
        imagen.className = "imagen-visor-movil";
        imagen.draggable = false;
        const anterior = iconos.ponerEn(this.movil.crear("button", "boton-visor-movil paso-visor-movil paso-anterior"), "anterior");
        anterior.type = "button";
        anterior.setAttribute("aria-label", idioma.texto("galeria.foto_anterior"));
        const siguiente = iconos.ponerEn(this.movil.crear("button", "boton-visor-movil paso-visor-movil paso-siguiente"), "siguiente");
        siguiente.type = "button";
        siguiente.setAttribute("aria-label", idioma.texto("galeria.foto_siguiente"));
        marco.append(anterior, imagen, siguiente);

        const pie = this.movil.crear("div", "pie-visor-movil");
        const descargar = this.movil.crear("a", "boton boton-descargar", idioma.texto("galeria.descargar"));
        pie.appendChild(descargar);
        let borrar = null;
        if (this.datos.puede_editar) {
            borrar = this.movil.boton(idioma.texto("comun.borrar"), "boton-borrar");
            pie.appendChild(borrar);
        }
        visor.append(barra, marco, pie);

        const mostrar = (nuevo) => {
            indice = (nuevo + fotos.length) % fotos.length;
            const foto = fotos[indice];
            imagen.src = IngeriarDatosGaleria.urlFoto(foto.id);
            imagen.alt = foto.nombre;
            posicion.textContent = idioma.texto("movil.foto_de", {actual: indice + 1, total: fotos.length});
            descargar.href = IngeriarDatosGaleria.urlFoto(foto.id, true);
            descargar.setAttribute("aria-label", idioma.texto("movil.descargar_foto", {nombre: foto.nombre}));
            anterior.hidden = siguiente.hidden = fotos.length < 2;
        };
        anterior.addEventListener("click", () => mostrar(indice - 1));
        siguiente.addEventListener("click", () => mostrar(indice + 1));
        cerrar.addEventListener("click", () => this.movil.cerrarCapa());

        // Deslizar: más de 50 px en horizontal (y más que en vertical) pasa de foto.
        let inicio = null;
        marco.addEventListener("pointerdown", (pulsacion) => {
            inicio = {x: pulsacion.clientX, y: pulsacion.clientY};
        });
        marco.addEventListener("pointerup", (suelta) => {
            if (!inicio) {
                return;
            }
            const dx = suelta.clientX - inicio.x;
            const dy = suelta.clientY - inicio.y;
            inicio = null;
            if (Math.abs(dx) > 50 && Math.abs(dx) > Math.abs(dy) && fotos.length > 1) {
                mostrar(indice + (dx < 0 ? 1 : -1));
            }
        });
        marco.addEventListener("pointercancel", () => {
            inicio = null;
        });

        const teclado = (tecla) => {
            if (tecla.key === "Escape") {
                this.movil.cerrarCapa();
            } else if (tecla.key === "ArrowLeft") {
                mostrar(indice - 1);
            } else if (tecla.key === "ArrowRight") {
                mostrar(indice + 1);
            }
        };
        document.addEventListener("keydown", teclado);

        const quitar = () => {
            document.removeEventListener("keydown", teclado);
            visor.remove();
            document.body.classList.remove("modal-abierto");
            if (ultimoFoco instanceof HTMLElement && document.contains(ultimoFoco)) {
                ultimoFoco.focus();
            }
        };
        if (borrar) {
            borrar.addEventListener("click", () => {
                const foto = fotos[indice];
                if (!confirm(idioma.texto("galeria.confirmar_borrar", {nombre: foto.nombre}))) {
                    return;
                }
                const datos = new FormData();
                datos.append("id", foto.id);
                this.datosGaleria.borrar(datos)
                    .then(() => {
                        // Se cierra el visor y se vuelve a pintar la pantalla sin la foto.
                        this.movil.cerrarCapa();
                        setTimeout(() => this.movil.repintar(), 0);
                    })
                    .catch((error) => alert(error.message));
            });
        }

        document.body.appendChild(visor);
        document.body.classList.add("modal-abierto");
        this.movil.abrirCapa(quitar);
        mostrar(indice);
        cerrar.focus();
    }

    // ---------- Subir fotos ----------

    // «inicial»: lo que se está viendo ({ronda, tipo, carpeta}), para proponerlo como destino.
    abrirSubida(inicial) {
        this.movil.abrir({
            titulo: idioma.texto("galeria.titulo_subir"),
            pintar: (zona) => this.pintarSubida(zona, inicial)
        });
    }

    pintarSubida(zona, inicial) {
        const formulario = this.movil.crear("form", "formulario-movil vista-superficie");
        zona.appendChild(formulario);
        const destino = new IngeriarDestinoGaleria({
            datosGaleria: this.datosGaleria,
            listado: this.datos,
            prefijo: "galeria-movil",
            inicial
        });
        destino.pintar(formulario)
            .then(() => {
                // Varias fotos a la vez; en el móvil, «image/*» ofrece también la cámara.
                const campoFotos = this.movil.crear("div", "campo");
                const etiquetaFotos = this.movil.crear("label", null, idioma.texto("galeria.fotos_formatos"));
                etiquetaFotos.htmlFor = "galeria-movil-fotos";
                const fotos = document.createElement("input");
                fotos.type = "file";
                fotos.id = "galeria-movil-fotos";
                fotos.multiple = true;
                fotos.required = true;
                fotos.accept = "image/jpeg,image/png,image/webp";
                const elegidas = this.movil.crear("small", null, idioma.texto("galeria.ayuda_subir"));
                fotos.addEventListener("change", () => {
                    elegidas.textContent = fotos.files.length
                        ? idioma.texto("movil.fotos_elegidas", {n: fotos.files.length})
                        : idioma.texto("galeria.ayuda_subir");
                });
                campoFotos.append(etiquetaFotos, fotos, elegidas);

                const progreso = document.createElement("progress");
                progreso.className = "progreso-movil";
                progreso.hidden = true;
                const guardar = this.movil.crear("button", "boton boton-crear boton-ancho-movil", idioma.texto("galeria.subir"));
                guardar.type = "submit";
                formulario.append(campoFotos, progreso, guardar);
                formulario.addEventListener("submit", (envio) => {
                    envio.preventDefault();
                    const lista = [...fotos.files].map((archivo) => ({archivo, subcarpeta: ""}));
                    guardar.disabled = true;
                    guardar.textContent = idioma.texto("galeria.subiendo");
                    progreso.hidden = false;
                    progreso.max = lista.length;
                    progreso.value = 0;
                    this.datosGaleria.subirEnTandas(destino.valor(), lista, Number(destino.opciones.maximo_por_subida) || 20,
                        (subidas, total) => {
                            progreso.value = subidas;
                            guardar.textContent = idioma.texto("galeria.subidas_de", {n: subidas, total});
                        })
                        .then(() => window.history.back())
                        .catch((error) => {
                            alert(error.subidas
                                ? idioma.texto("galeria.subida_parada", {n: error.subidas, total: lista.length}) + " " + error.message
                                : error.message);
                            guardar.disabled = false;
                            guardar.textContent = idioma.texto("galeria.subir");
                        });
                });
            })
            .catch((error) => this.movil.mensaje(zona, error.message, "aviso-error"));
    }
}
