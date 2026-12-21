// E-48: Galería en la interfaz móvil: álbumes (eventos con fotos, por ronda), cuadrícula de
// fotos de un álbum, visor a pantalla completa con deslizamiento y, para quien puede
// (el servidor lo dice en «puede_editar» y lo vuelve a comprobar), subir y borrar fotos.
// Pide con la capa de datos (IngeriarDatosGaleria e IngeriarDatosEventos).
class IngeriarMovilGaleria {
    constructor({movil, utilidades, datosGaleria, datosEventos}) {
        this.movil = movil;
        this.utilidades = utilidades;
        this.datosGaleria = datosGaleria;
        this.datosEventos = datosEventos;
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

    // ---------- Álbumes ----------

    pintarAlbumes(zona) {
        const cuerpo = this.movil.crear("div", "cuerpo-galeria-movil");
        zona.appendChild(cuerpo);
        this.movil.mensaje(cuerpo, idioma.texto("movil.cargando"));
        this.cargar()
            .then((datos) => {
                cuerpo.replaceChildren();
                if (datos.puede_editar) {
                    cuerpo.appendChild(this.movil.boton(idioma.texto("galeria.subir_fotos"), "boton-crear boton-ancho-movil",
                        () => this.abrirSubida(null)));
                }
                const grupos = IngeriarDatosGaleria.albumes(datos);
                if (!grupos.length) {
                    this.movil.mensaje(cuerpo, idioma.texto(datos.puede_editar ? "galeria.vacia_editor" : "galeria.vacia_tutor"));
                }
                grupos.forEach((grupo) => {
                    cuerpo.appendChild(this.movil.titulo(grupo.ronda));
                    const lista = this.movil.crear("div", "lista-movil");
                    grupo.eventos.forEach((evento) => lista.appendChild(this.crearAlbum(evento)));
                    cuerpo.appendChild(lista);
                });
            })
            .catch((error) => {
                cuerpo.replaceChildren();
                this.movil.mensaje(cuerpo, error.message, "aviso-error");
            });
    }

    // Álbum: portada (la primera foto), nombre, fecha y número de fotos.
    crearAlbum(evento) {
        const boton = this.movil.crear("button", "fila-movil album-movil");
        boton.type = "button";
        const portada = this.movil.crear("span", "portada-album-movil");
        portada.setAttribute("aria-hidden", "true");
        const textos = this.movil.crear("span", "textos-fila-movil");
        textos.append(
            this.movil.crear("strong", null, evento.nombre),
            this.movil.crear("span", "detalle-fila-movil", this.fecha(evento.fecha_inicio) + " · " + this.textoFotos(evento.fotos.length))
        );
        const flecha = this.movil.crear("span", "flecha-fila-movil", "›");
        flecha.setAttribute("aria-hidden", "true");
        boton.append(portada, textos, flecha);
        boton.addEventListener("click", () => this.abrirAlbum(evento.id));
        this.utilidades.encolarMiniatura(IngeriarDatosGaleria.urlFoto(evento.fotos[0].id), portada, evento.fotos[0].nombre, "");
        return boton;
    }

    // ---------- Fotos de un álbum ----------

    abrirAlbum(id) {
        const evento = IngeriarDatosGaleria.buscarAlbum(this.datos, id);
        this.movil.abrir({
            titulo: evento ? evento.nombre : idioma.texto("movil.galeria"),
            pintar: (zona) => this.cargar()
                .then((datos) => {
                    const actual = IngeriarDatosGaleria.buscarAlbum(datos, id);
                    if (!actual) {
                        this.movil.mensaje(zona, idioma.texto("movil.album_vacio"));
                        return;
                    }
                    this.pintarAlbum(zona, actual);
                })
                .catch((error) => this.movil.mensaje(zona, error.message, "aviso-error"))
        });
    }

    pintarAlbum(zona, evento) {
        zona.appendChild(this.movil.crear("p", "detalle-fila-movil",
            this.fecha(evento.fecha_inicio) + " · " + this.textoFotos(evento.fotos.length)));
        if (this.datos.puede_editar) {
            zona.appendChild(this.movil.boton(idioma.texto("galeria.subir_fotos"), "boton-crear boton-ancho-movil",
                () => this.abrirSubida(evento.id)));
        }
        const rejilla = this.movil.crear("div", "rejilla-fotos-movil");
        evento.fotos.forEach((foto, indice) => {
            const boton = this.movil.crear("button", "foto-movil");
            boton.type = "button";
            boton.setAttribute("aria-label", idioma.texto("galeria.ver_foto", {nombre: foto.nombre}));
            boton.addEventListener("click", () => this.abrirVisor(evento, indice));
            rejilla.appendChild(boton);
            this.utilidades.encolarMiniatura(IngeriarDatosGaleria.urlFoto(foto.id), boton, foto.nombre);
        });
        zona.appendChild(rejilla);
    }

    // ---------- Visor ----------

    // A pantalla completa. Se pasa de foto deslizando el dedo (o con las flechas del
    // teclado y los botones ‹ ›); Atrás del móvil, × o Escape lo cierran.
    abrirVisor(evento, indice) {
        const ultimoFoco = document.activeElement;
        const visor = this.movil.crear("div", "visor-movil");
        visor.setAttribute("role", "dialog");
        visor.setAttribute("aria-modal", "true");
        visor.setAttribute("aria-label", idioma.texto("galeria.visor"));
        visor.tabIndex = -1;

        const barra = this.movil.crear("div", "barra-visor-movil");
        const posicion = this.movil.crear("span", "posicion-visor-movil");
        posicion.setAttribute("aria-live", "polite");
        const cerrar = this.movil.crear("button", "boton-visor-movil", "×");
        cerrar.type = "button";
        cerrar.setAttribute("aria-label", idioma.texto("galeria.cerrar_visor"));
        barra.append(posicion, cerrar);

        const marco = this.movil.crear("div", "marco-visor-movil");
        const imagen = document.createElement("img");
        imagen.className = "imagen-visor-movil";
        imagen.draggable = false;
        const anterior = this.movil.crear("button", "boton-visor-movil paso-visor-movil paso-anterior", "‹");
        anterior.type = "button";
        anterior.setAttribute("aria-label", idioma.texto("galeria.foto_anterior"));
        const siguiente = this.movil.crear("button", "boton-visor-movil paso-visor-movil paso-siguiente", "›");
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
            indice = (nuevo + evento.fotos.length) % evento.fotos.length;
            const foto = evento.fotos[indice];
            imagen.src = IngeriarDatosGaleria.urlFoto(foto.id);
            imagen.alt = foto.nombre;
            posicion.textContent = idioma.texto("movil.foto_de", {actual: indice + 1, total: evento.fotos.length});
            descargar.href = IngeriarDatosGaleria.urlFoto(foto.id, true);
            descargar.setAttribute("aria-label", idioma.texto("movil.descargar_foto", {nombre: foto.nombre}));
            anterior.hidden = siguiente.hidden = evento.fotos.length < 2;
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
            if (Math.abs(dx) > 50 && Math.abs(dx) > Math.abs(dy) && evento.fotos.length > 1) {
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
                const foto = evento.fotos[indice];
                if (!confirm(idioma.texto("galeria.confirmar_borrar", {nombre: foto.nombre}))) {
                    return;
                }
                const datos = new FormData();
                datos.append("id", foto.id);
                this.datosGaleria.borrar(datos)
                    .then(() => {
                        // Se cierra el visor y se vuelve a pintar el álbum sin la foto.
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

    abrirSubida(idEvento) {
        this.movil.abrir({
            titulo: idioma.texto("galeria.titulo_subir"),
            pintar: (zona) => this.pintarSubida(zona, idEvento)
        });
    }

    pintarSubida(zona, idEvento) {
        const formulario = this.movil.crear("form", "formulario-movil vista-superficie");
        zona.appendChild(formulario);
        this.datosEventos.cargar()
            .then((registros) => {
                const campoEvento = this.movil.crear("div", "campo");
                const etiquetaEvento = this.movil.crear("label", null, idioma.texto("galeria.evento"));
                etiquetaEvento.htmlFor = "galeria-movil-evento";
                const selector = document.createElement("select");
                selector.id = "galeria-movil-evento";
                selector.name = "evento";
                selector.required = true;
                registros.slice()
                    .sort((a, b) => String(b.fecha_inicio).localeCompare(String(a.fecha_inicio)))
                    .forEach((evento) => {
                        const opcion = this.movil.crear("option", null, this.fecha(evento.fecha_inicio) + " · " + evento.nombre);
                        opcion.value = evento.id;
                        selector.appendChild(opcion);
                    });
                // Sin álbum abierto, el último evento que ya ha empezado (las fotos son de algo
                // que ya ha pasado); la lista va del más reciente al más antiguo.
                const ahora = IngeriarDatosEventos.formatearFecha(new Date());
                const empezado = registros
                    .filter((evento) => String(evento.fecha_inicio).substring(0, 10) <= ahora)
                    .sort((a, b) => String(b.fecha_inicio).localeCompare(String(a.fecha_inicio)))[0];
                if (idEvento || empezado) {
                    selector.value = String(idEvento || empezado.id);
                }
                campoEvento.append(etiquetaEvento, selector);

                // Varias fotos a la vez; en el móvil, «image/*» ofrece también la cámara.
                const campoFotos = this.movil.crear("div", "campo");
                const etiquetaFotos = this.movil.crear("label", null, idioma.texto("galeria.fotos_formatos"));
                etiquetaFotos.htmlFor = "galeria-movil-fotos";
                const fotos = document.createElement("input");
                fotos.type = "file";
                fotos.id = "galeria-movil-fotos";
                fotos.name = "fotos[]";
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

                const guardar = this.movil.crear("button", "boton boton-crear boton-ancho-movil", idioma.texto("galeria.subir"));
                guardar.type = "submit";
                formulario.append(campoEvento, campoFotos, guardar);
                formulario.addEventListener("submit", (envio) => {
                    envio.preventDefault();
                    guardar.disabled = true;
                    guardar.textContent = idioma.texto("galeria.subiendo");
                    this.datosGaleria.subir(new FormData(formulario))
                        .then(() => window.history.back())
                        .catch((error) => {
                            alert(error.message);
                            guardar.disabled = false;
                            guardar.textContent = idioma.texto("galeria.subir");
                        });
                });
            })
            .catch((error) => this.movil.mensaje(zona, error.message, "aviso-error"));
    }
}
