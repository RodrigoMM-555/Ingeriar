// Galería de fotografías (E-03; reorganizada por rondas en E-41).
// Navegación por carpetas: rondas → ronda (tipos de evento y «Drive») →
//   - un tipo: todas sus fotos juntas, en franjas (una por evento y «Sin evento concreto»);
//   - el Drive: sus subcarpetas y sus fotos.
// Quien puede (galeria.subir) sube fotos eligiendo ronda, tipo y evento (o el Drive, también
// con una carpeta entera), mueve fotos y gestiona las carpetas del Drive. Los permisos los
// decide el servidor (api/galeria.php); aquí solo se ocultan los botones que no puede usar.
class IngeriarGaleria {
    constructor({utilidades, contenedor, datosGaleria = null, datosEventos = null}) {
        this.utilidades = utilidades;
        // E-48: capa de datos de la galería («this.datos» es lo listado).
        this.datosGaleria = datosGaleria || new IngeriarDatosGaleria({utilidades});
        this.datosEventos = datosEventos;
        this.contenedor = contenedor;
        this.datos = {puede_editar: false, rondas: []};
        this.ruta = {ronda: null, tipo: null, drive: false, carpeta: null};
        // Con «Seleccionar», los ids de las fotos elegidas (null = sin selección).
        this.seleccion = null;
        this.visor = null;
    }

    cargar() {
        return this.datosGaleria.listar()
            .then((datos) => {
                this.datos = datos;
                this.corregirRuta();
                this.render();
            });
    }

    // Si lo que estaba abierto ya no existe (por ejemplo, tras mover sus últimas fotos), se
    // vuelve al nivel superior que siga existiendo.
    corregirRuta() {
        const ronda = this.rondaActual();
        if (this.ruta.ronda !== null && !ronda) {
            this.ruta = {ronda: null, tipo: null, drive: false, carpeta: null};
            return;
        }
        if (this.ruta.tipo && !IngeriarDatosGaleria.buscarTipo(ronda, this.ruta.tipo)) {
            this.ruta.tipo = null;
        }
        if (this.ruta.drive && this.ruta.carpeta !== null && !IngeriarDatosGaleria.buscarCarpeta(ronda, this.ruta.carpeta)) {
            this.ruta.carpeta = null;
        }
    }

    rondaActual() {
        return IngeriarDatosGaleria.buscarRonda(this.datos, this.ruta.ronda);
    }

    // Carpeta del Drive abierta (la raíz si no hay ninguna); vacía si la ronda aún no tiene Drive.
    carpetaActual() {
        return IngeriarDatosGaleria.buscarCarpeta(this.rondaActual(), this.ruta.carpeta) || {carpetas: [], fotos: []};
    }

    // Fotos de lo que se está viendo, en el orden en que salen (para el visor y la selección).
    fotosVisibles() {
        if (this.ruta.tipo) {
            return IngeriarDatosGaleria.fotosDeTipo(IngeriarDatosGaleria.buscarTipo(this.rondaActual(), this.ruta.tipo));
        }
        return this.ruta.drive ? this.carpetaActual().fotos : [];
    }

    render() {
        this.utilidades.vaciarColaMiniaturas();
        const seccion = document.querySelector(this.contenedor);
        seccion.className = "vista vista-galeria";
        seccion.replaceChildren();
        seccion.append(this.crearCabecera(), this.crearMigas());
        if (this.seleccion) {
            seccion.appendChild(this.crearBarraSeleccion());
        }

        const contenido = document.createElement("div");
        contenido.className = "contenido-galeria";
        seccion.appendChild(contenido);

        const ronda = this.rondaActual();
        if (this.ruta.tipo) {
            this.renderTipo(contenido, IngeriarDatosGaleria.buscarTipo(ronda, this.ruta.tipo));
        } else if (this.ruta.drive) {
            this.renderDrive(contenido);
        } else if (ronda) {
            const carpetas = ronda.tipos.map((tipo) => ({
                nombre: tipo.nombre,
                detalle: idioma.texto("galeria.eventos", {n: IngeriarDatosGaleria.eventosDeTipo(tipo)}) + " · " +
                    this.textoFotos(IngeriarDatosGaleria.fotosDeTipo(tipo).length),
                abrir: () => this.abrir({tipo: tipo.codigo})
            }));
            // El Drive sale siempre para quien puede subir, aunque esté vacío.
            if (ronda.drive || this.datos.puede_editar) {
                carpetas.push({
                    nombre: idioma.texto("galeria.drive"),
                    detalle: this.detalleCarpeta(ronda.drive || {carpetas: [], fotos: []}),
                    abrir: () => this.abrir({drive: true, carpeta: null}),
                    clase: "carpeta-drive"
                });
            }
            this.renderCarpetas(contenido, carpetas);
        } else {
            this.renderCarpetas(contenido, this.datos.rondas.map((datosRonda) => ({
                nombre: datosRonda.nombre,
                detalle: this.textoFotos(IngeriarDatosGaleria.contarRonda(datosRonda)),
                abrir: () => this.abrir({ronda: datosRonda.ano})
            })));
        }
    }

    crearCabecera() {
        const cabecera = document.createElement("div");
        cabecera.className = "cabecera-galeria";
        const titulo = document.createElement("h2");
        titulo.textContent = idioma.texto("menu.galeria");
        const botones = document.createElement("div");
        botones.className = "botones-galeria";
        cabecera.append(titulo, botones);
        if (!this.datos.puede_editar) {
            return cabecera;
        }
        const boton = (texto, clase, alPulsar) => {
            const elemento = document.createElement("button");
            elemento.type = "button";
            elemento.className = "boton " + clase;
            elemento.textContent = texto;
            elemento.onclick = alPulsar;
            botones.appendChild(elemento);
        };
        if (this.ruta.drive) {
            boton(idioma.texto("galeria.nueva_carpeta"), "boton-editar", () => this.nuevaCarpeta());
            if (this.ruta.carpeta !== null) {
                boton(idioma.texto("galeria.renombrar_carpeta"), "boton-editar", () => this.renombrarCarpeta());
                boton(idioma.texto("galeria.mover_carpeta"), "boton-editar", () => this.moverCarpeta());
                boton(idioma.texto("galeria.borrar_carpeta"), "boton-borrar", () => this.borrarCarpeta());
            }
        }
        if (this.fotosVisibles().length && !this.seleccion) {
            boton(idioma.texto("galeria.seleccionar"), "boton-editar", () => {
                this.seleccion = new Set();
                this.render();
            });
        }
        boton(idioma.texto("galeria.subir_fotos"), "boton-crear", () => this.mostrarFormularioSubida());
        return cabecera;
    }

    // Barra de la selección: cuántas hay elegidas, moverlas y salir de la selección.
    crearBarraSeleccion() {
        const barra = document.createElement("div");
        barra.className = "barra-seleccion-galeria vista-superficie";
        barra.setAttribute("role", "region");
        barra.setAttribute("aria-label", idioma.texto("galeria.seleccion"));
        const cuenta = document.createElement("span");
        cuenta.setAttribute("aria-live", "polite");
        cuenta.textContent = idioma.texto("galeria.elegidas", {n: this.seleccion.size});
        const todas = document.createElement("button");
        todas.type = "button";
        todas.className = "boton boton-editar";
        todas.textContent = idioma.texto("galeria.elegir_todas");
        todas.onclick = () => {
            this.fotosVisibles().forEach((foto) => this.seleccion.add(foto.id));
            this.render();
        };
        const mover = document.createElement("button");
        mover.type = "button";
        mover.className = "boton boton-crear";
        mover.textContent = idioma.texto("galeria.mover_elegidas");
        mover.disabled = this.seleccion.size === 0;
        mover.onclick = () => this.mostrarFormularioMover([...this.seleccion]);
        const salir = document.createElement("button");
        salir.type = "button";
        salir.className = "boton boton-cancelar";
        salir.textContent = idioma.texto("comun.cancelar");
        salir.onclick = () => {
            this.seleccion = null;
            this.render();
        };
        barra.append(cuenta, todas, mover, salir);
        this.barraSeleccion = {cuenta, mover};
        return barra;
    }

    abrir(cambio) {
        Object.assign(this.ruta, cambio);
        this.seleccion = null;
        this.render();
    }

    crearMigas() {
        // No se usa <nav> para no heredar los estilos del menú lateral.
        const migas = document.createElement("div");
        migas.className = "migas-galeria";
        migas.setAttribute("role", "navigation");
        migas.setAttribute("aria-label", idioma.texto("galeria.ubicacion"));
        const niveles = [{texto: idioma.texto("galeria.todas_rondas"), ruta: {ronda: null, tipo: null, drive: false, carpeta: null}}];
        const ronda = this.rondaActual();
        if (ronda) {
            niveles.push({texto: ronda.nombre, ruta: {ronda: ronda.ano, tipo: null, drive: false, carpeta: null}});
        }
        if (this.ruta.tipo) {
            niveles.push({texto: IngeriarDatosGaleria.buscarTipo(ronda, this.ruta.tipo).nombre, ruta: null});
        }
        if (this.ruta.drive) {
            niveles.push({texto: idioma.texto("galeria.drive"), ruta: {ronda: this.ruta.ronda, tipo: null, drive: true, carpeta: null}});
            IngeriarDatosGaleria.rutaCarpeta(ronda, this.ruta.carpeta).forEach((paso) => {
                niveles.push({texto: paso.nombre, ruta: {ronda: this.ruta.ronda, tipo: null, drive: true, carpeta: paso.id}});
            });
        }
        niveles.forEach((nivel, indice) => {
            if (indice > 0) {
                const separador = document.createElement("span");
                separador.className = "separador-migas";
                separador.appendChild(iconos.crear("siguiente"));
                separador.setAttribute("aria-hidden", "true");
                migas.appendChild(separador);
            }
            const ultimo = indice === niveles.length - 1;
            const elemento = document.createElement(ultimo ? "span" : "a");
            elemento.textContent = nivel.texto;
            if (!ultimo) {
                elemento.href = "#";
                elemento.onclick = (evento) => {
                    evento.preventDefault();
                    this.ruta = {...nivel.ruta};
                    this.seleccion = null;
                    this.render();
                };
            } else {
                elemento.setAttribute("aria-current", "page");
            }
            migas.appendChild(elemento);
        });
        return migas;
    }

    detalleCarpeta(carpeta) {
        const partes = [];
        if (carpeta.carpetas.length) {
            partes.push(idioma.texto("galeria.carpetas", {n: carpeta.carpetas.length}));
        }
        partes.push(this.textoFotos(IngeriarDatosGaleria.contarCarpeta(carpeta)));
        return partes.join(" · ");
    }

    renderCarpetas(contenido, carpetas) {
        if (carpetas.length === 0) {
            this.mensajeVacio(contenido);
            return;
        }
        const rejilla = document.createElement("div");
        rejilla.className = "rejilla-carpetas";
        carpetas.forEach((carpeta) => {
            const boton = document.createElement("button");
            boton.type = "button";
            boton.className = "carpeta-galeria vista-superficie" + (carpeta.clase ? " " + carpeta.clase : "");
            const icono = document.createElement("span");
            icono.className = "icono-carpeta";
            icono.setAttribute("aria-hidden", "true");
            const nombre = document.createElement("strong");
            nombre.textContent = carpeta.nombre;
            const detalle = document.createElement("span");
            detalle.textContent = carpeta.detalle;
            boton.append(icono, nombre, detalle);
            boton.onclick = carpeta.abrir;
            rejilla.appendChild(boton);
        });
        contenido.appendChild(rejilla);
    }

    mensajeVacio(contenido) {
        const vacio = document.createElement("p");
        vacio.className = "sin-datos";
        vacio.textContent = idioma.texto(this.datos.puede_editar ? "galeria.vacia_editor" : "galeria.vacia");
        contenido.appendChild(vacio);
    }

    // Todas las fotos del tipo, en franjas como las de facturas: una por evento (la fecha y
    // cuántas fotos tiene) y, al final, «Sin evento concreto». Las franjas se pueden plegar.
    renderTipo(contenido, tipo) {
        const fotos = IngeriarDatosGaleria.fotosDeTipo(tipo);
        let posicion = 0;
        tipo.grupos.forEach((grupo) => {
            const franja = document.createElement("details");
            franja.className = "grupo-galeria";
            franja.open = true;
            const separador = document.createElement("summary");
            separador.className = "separador-galeria";
            const nombre = document.createElement("span");
            nombre.textContent = grupo.evento ? grupo.evento.nombre : idioma.texto("galeria.sin_evento");
            const resumen = document.createElement("small");
            resumen.textContent = (grupo.evento ? this.formatearFecha(grupo.evento.fecha_inicio) + " · " : "") +
                this.textoFotos(grupo.fotos.length);
            separador.append(nombre, resumen);
            franja.append(separador, this.crearRejillaFotos(grupo.fotos, fotos, posicion));
            posicion += grupo.fotos.length;
            contenido.appendChild(franja);
        });
    }

    renderDrive(contenido) {
        const carpeta = this.carpetaActual();
        if (!carpeta.carpetas.length && !carpeta.fotos.length) {
            this.mensajeVacio(contenido);
            return;
        }
        if (carpeta.carpetas.length) {
            this.renderCarpetas(contenido, carpeta.carpetas.map((hija) => ({
                nombre: hija.nombre,
                detalle: this.detalleCarpeta(hija),
                abrir: () => this.abrir({carpeta: hija.id})
            })));
        }
        if (carpeta.fotos.length) {
            contenido.appendChild(this.crearRejillaFotos(carpeta.fotos, carpeta.fotos, 0));
        }
    }

    // Rejilla de miniaturas. «todas» son las fotos que recorre el visor y «desde», la posición
    // de la primera de esta rejilla entre ellas. Con la selección activa, cada miniatura se
    // marca o desmarca en lugar de abrir el visor.
    crearRejillaFotos(fotos, todas, desde) {
        const rejilla = document.createElement("div");
        rejilla.className = "rejilla-fotos";
        fotos.forEach((foto, indice) => {
            const boton = document.createElement("button");
            boton.type = "button";
            boton.className = "miniatura-foto";
            boton.textContent = idioma.texto("comun.cargando");
            if (this.seleccion) {
                const elegida = this.seleccion.has(foto.id);
                boton.classList.toggle("miniatura-elegida", elegida);
                boton.setAttribute("aria-pressed", String(elegida));
                boton.setAttribute("aria-label", idioma.texto("galeria.elegir_foto", {nombre: foto.nombre}));
                // Se marca en el sitio, sin volver a pintar la vista (las miniaturas no se recargan).
                boton.onclick = () => {
                    const ahora = !this.seleccion.has(foto.id);
                    if (ahora) {
                        this.seleccion.add(foto.id);
                    } else {
                        this.seleccion.delete(foto.id);
                    }
                    boton.classList.toggle("miniatura-elegida", ahora);
                    boton.setAttribute("aria-pressed", String(ahora));
                    this.barraSeleccion.cuenta.textContent = idioma.texto("galeria.elegidas", {n: this.seleccion.size});
                    this.barraSeleccion.mover.disabled = this.seleccion.size === 0;
                };
            } else {
                boton.setAttribute("aria-label", idioma.texto("galeria.ver_foto", {nombre: foto.nombre}));
                boton.onclick = () => this.abrirVisor(todas, desde + indice);
            }
            rejilla.appendChild(boton);
            this.utilidades.encolarMiniatura(IngeriarDatosGaleria.urlFoto(foto.id), boton, foto.nombre);
        });
        return rejilla;
    }

    abrirVisor(fotos, indice) {
        this.cerrarVisor();
        const ultimoFoco = document.activeElement;
        const visor = document.createElement("div");
        visor.className = "visor-galeria";
        visor.setAttribute("role", "dialog");
        visor.setAttribute("aria-modal", "true");
        visor.setAttribute("aria-label", idioma.texto("galeria.visor"));

        const imagen = document.createElement("img");
        const pie = document.createElement("div");
        pie.className = "pie-visor";
        const nombre = document.createElement("span");
        const descargar = document.createElement("a");
        descargar.className = "boton boton-descargar";
        descargar.textContent = idioma.texto("galeria.descargar");
        pie.append(nombre, descargar);

        const mover = document.createElement("button");
        const borrar = document.createElement("button");
        if (this.datos.puede_editar) {
            mover.type = "button";
            mover.className = "boton boton-editar";
            mover.textContent = idioma.texto("galeria.mover");
            borrar.type = "button";
            borrar.className = "boton boton-borrar";
            borrar.textContent = idioma.texto("comun.borrar");
            pie.append(mover, borrar);
        }

        const anterior = this.crearBotonVisor("anterior", idioma.texto("galeria.foto_anterior"), "visor-anterior");
        const siguiente = this.crearBotonVisor("siguiente", idioma.texto("galeria.foto_siguiente"), "visor-siguiente");
        const cerrar = this.crearBotonVisor("cerrar", idioma.texto("galeria.cerrar_visor"), "visor-cerrar");

        const mostrar = (nuevoIndice) => {
            indice = (nuevoIndice + fotos.length) % fotos.length;
            const foto = fotos[indice];
            imagen.src = IngeriarDatosGaleria.urlFoto(foto.id);
            imagen.alt = foto.nombre;
            nombre.textContent = idioma.texto("galeria.posicion", {
                nombre: foto.nombre,
                actual: indice + 1,
                total: fotos.length
            });
            descargar.href = IngeriarDatosGaleria.urlFoto(foto.id, true);
            anterior.hidden = siguiente.hidden = fotos.length < 2;
        };

        anterior.onclick = () => mostrar(indice - 1);
        siguiente.onclick = () => mostrar(indice + 1);
        cerrar.onclick = () => this.cerrarVisor();
        borrar.onclick = () => this.borrarFoto(fotos[indice]);
        mover.onclick = () => {
            const foto = fotos[indice];
            this.cerrarVisor();
            this.mostrarFormularioMover([foto.id]);
        };
        visor.onclick = (clic) => {
            if (clic.target === visor) {
                this.cerrarVisor();
            }
        };
        const teclado = (tecla) => {
            if (tecla.key === "Escape") {
                this.cerrarVisor();
            } else if (tecla.key === "ArrowLeft") {
                mostrar(indice - 1);
            } else if (tecla.key === "ArrowRight") {
                mostrar(indice + 1);
            }
        };
        document.addEventListener("keydown", teclado);

        visor.append(cerrar, anterior, imagen, siguiente, pie);
        document.body.appendChild(visor);
        document.body.classList.add("modal-abierto");
        this.visor = {elemento: visor, teclado, ultimoFoco};
        mostrar(indice);
        cerrar.focus();
    }

    // E-50: icono es el nombre de nucleo/iconos.js.
    crearBotonVisor(icono, etiqueta, clase) {
        const boton = document.createElement("button");
        boton.type = "button";
        boton.className = "boton-visor " + clase;
        iconos.ponerEn(boton, icono);
        boton.setAttribute("aria-label", etiqueta);
        return boton;
    }

    cerrarVisor() {
        if (!this.visor) {
            return;
        }
        document.removeEventListener("keydown", this.visor.teclado);
        this.visor.elemento.remove();
        document.body.classList.remove("modal-abierto");
        if (this.visor.ultimoFoco instanceof HTMLElement && document.contains(this.visor.ultimoFoco)) {
            this.visor.ultimoFoco.focus();
        }
        this.visor = null;
    }

    borrarFoto(foto) {
        if (!confirm(idioma.texto("galeria.confirmar_borrar", {nombre: foto.nombre}))) {
            return;
        }
        const datos = new FormData();
        datos.append("id", foto.id);
        this.datosGaleria.borrar(datos)
            .then(() => {
                this.cerrarVisor();
                return this.cargar();
            })
            .catch((error) => alert(error.message));
    }

    // ---------- Ventanas ----------

    // Lo que se está viendo, para proponerlo como destino.
    destinoInicial() {
        return {
            ronda: this.ruta.ronda,
            tipo: this.ruta.drive ? "drive" : this.ruta.tipo,
            carpeta: this.ruta.drive ? this.ruta.carpeta ?? 0 : null
        };
    }

    // Ventana con un formulario: título, campos, botón de enviar y «Cancelar». «alEnviar»
    // recibe el formulario y el botón y devuelve una promesa; si se cumple, se cierra y se
    // vuelve a listar.
    abrirVentana(tituloTexto, textoBoton, pintarCampos, alEnviar) {
        const modal = document.querySelector("#modal-formulario");
        const contenedor = document.querySelector("#contenedor-formulario");
        contenedor.replaceChildren();
        const titulo = this.utilidades.crearCabeceraModal(tituloTexto);
        const formulario = document.createElement("form");
        formulario.className = "formulario vista-superficie vista-formulario formulario-galeria";
        const campos = document.createElement("div");
        campos.className = "campos-galeria";
        const acciones = document.createElement("div");
        acciones.className = "acciones-formulario";
        const enviar = document.createElement("button");
        enviar.type = "submit";
        enviar.className = "boton boton-crear";
        enviar.textContent = textoBoton;
        const cancelar = document.createElement("button");
        cancelar.type = "button";
        cancelar.className = "boton boton-cancelar";
        cancelar.textContent = idioma.texto("comun.cancelar");
        cancelar.onclick = () => this.cerrarModal();
        acciones.append(enviar, cancelar);
        formulario.append(campos, acciones);
        contenedor.append(titulo, formulario);
        modal.hidden = false;
        document.body.classList.add("modal-abierto");

        return Promise.resolve(pintarCampos(campos)).then(() => {
            this.utilidades.avisoObligatorios(formulario);
            formulario.querySelector("select, input")?.focus();
            formulario.onsubmit = (envio) => {
                envio.preventDefault();
                enviar.disabled = true;
                Promise.resolve(alEnviar(formulario, enviar))
                    .then(() => {
                        this.cerrarModal();
                        this.seleccion = null;
                        return this.cargar();
                    })
                    .catch((error) => {
                        alert(error.message);
                        enviar.disabled = false;
                        enviar.textContent = textoBoton;
                    });
            };
        }).catch((error) => {
            this.cerrarModal();
            alert(error.message);
        });
    }

    mostrarFormularioSubida() {
        let destino = null;
        let fotos = null;
        let carpetaEntera = null;
        let campoCarpetaEntera = null;
        let progreso = null;
        let avance = null;
        return this.abrirVentana(idioma.texto("galeria.titulo_subir"), idioma.texto("galeria.subir"), (campos) => {
            destino = new IngeriarDestinoGaleria({
                datosGaleria: this.datosGaleria,
                listado: this.datos,
                prefijo: "galeria-subir",
                inicial: this.destinoInicial(),
                // La carpeta entera solo tiene sentido en el Drive.
                alCambiar: (valor) => {
                    if (campoCarpetaEntera) {
                        campoCarpetaEntera.hidden = valor.destino !== "drive";
                    }
                }
            });

            const campoFotos = document.createElement("div");
            campoFotos.className = "campo";
            const etiquetaFotos = document.createElement("label");
            etiquetaFotos.textContent = idioma.texto("galeria.fotos_formatos");
            etiquetaFotos.htmlFor = "galeria-fotos";
            fotos = document.createElement("input");
            fotos.type = "file";
            fotos.id = "galeria-fotos";
            fotos.multiple = true;
            fotos.accept = "image/jpeg,image/png,image/webp";
            const ayuda = document.createElement("small");
            ayuda.textContent = idioma.texto("galeria.ayuda_subir");
            campoFotos.append(etiquetaFotos, fotos, ayuda);

            // Una carpeta del ordenador con sus subcarpetas (solo en el Drive).
            campoCarpetaEntera = document.createElement("div");
            campoCarpetaEntera.className = "campo";
            const etiquetaCarpeta = document.createElement("label");
            etiquetaCarpeta.textContent = idioma.texto("galeria.carpeta_entera");
            etiquetaCarpeta.htmlFor = "galeria-carpeta-entera";
            carpetaEntera = document.createElement("input");
            carpetaEntera.type = "file";
            carpetaEntera.id = "galeria-carpeta-entera";
            carpetaEntera.webkitdirectory = true;
            carpetaEntera.multiple = true;
            const ayudaCarpeta = document.createElement("small");
            ayudaCarpeta.textContent = idioma.texto("galeria.ayuda_carpeta_entera");
            campoCarpetaEntera.append(etiquetaCarpeta, carpetaEntera, ayudaCarpeta);
            campoCarpetaEntera.hidden = true;

            const campoProgreso = document.createElement("div");
            campoProgreso.className = "progreso-galeria";
            progreso = document.createElement("progress");
            progreso.max = 1;
            progreso.value = 0;
            avance = document.createElement("span");
            avance.setAttribute("aria-live", "polite");
            campoProgreso.append(progreso, avance);
            campoProgreso.hidden = true;

            return destino.pintar(campos).then(() => {
                campos.append(campoFotos, campoCarpetaEntera, campoProgreso);
                campoCarpetaEntera.hidden = destino.valor().destino !== "drive";
            });
        }, (formulario, enviar) => {
            const valor = destino.valor();
            // Fotos sueltas y, en el Drive, las de la carpeta entera con su ruta dentro de ella.
            const lista = [...fotos.files].map((archivo) => ({archivo, subcarpeta: ""}));
            let saltadas = 0;
            if (valor.destino === "drive") {
                [...carpetaEntera.files].forEach((archivo) => {
                    if (!IngeriarDatosGaleria.extensionValida(archivo)) {
                        saltadas++;
                        return;
                    }
                    const ruta = (archivo.webkitRelativePath || archivo.name).split("/");
                    lista.push({archivo, subcarpeta: ruta.slice(0, -1).join("/")});
                });
            }
            if (!lista.length) {
                return Promise.reject(new Error(idioma.texto("galeria.elige_fotos")));
            }
            enviar.textContent = idioma.texto("galeria.subiendo");
            progreso.parentElement.hidden = false;
            progreso.max = lista.length;
            const mostrarAvance = (subidas) => {
                progreso.value = subidas;
                avance.textContent = idioma.texto("galeria.subidas_de", {n: subidas, total: lista.length});
            };
            mostrarAvance(0);
            return this.datosGaleria.subirEnTandas(valor, lista, Number(destino.opciones.maximo_por_subida) || 20, mostrarAvance)
                .then(() => {
                    if (saltadas) {
                        alert(idioma.texto("galeria.saltados", {n: saltadas}));
                    }
                })
                .catch((error) => {
                    // Lo ya subido se queda: se avisa de cuántas y se vuelve a listar.
                    if (error.subidas) {
                        this.cargar();
                        throw new Error(idioma.texto("galeria.subida_parada", {n: error.subidas, total: lista.length}) +
                            " " + error.message);
                    }
                    throw error;
                });
        });
    }

    mostrarFormularioMover(ids) {
        let destino = null;
        return this.abrirVentana(idioma.texto("galeria.titulo_mover", {n: ids.length}), idioma.texto("galeria.mover"), (campos) => {
            destino = new IngeriarDestinoGaleria({
                datosGaleria: this.datosGaleria,
                listado: this.datos,
                prefijo: "galeria-mover",
                inicial: this.destinoInicial()
            });
            return destino.pintar(campos);
        }, () => this.datosGaleria.mover(ids, destino.valor()));
    }

    // ---------- Carpetas del Drive ----------

    campoNombre(campos, valor = "") {
        const campo = document.createElement("div");
        campo.className = "campo";
        const etiqueta = document.createElement("label");
        etiqueta.textContent = idioma.texto("galeria.nombre_carpeta");
        etiqueta.htmlFor = "galeria-nombre-carpeta";
        const entrada = document.createElement("input");
        entrada.id = "galeria-nombre-carpeta";
        entrada.required = true;
        entrada.maxLength = 100;
        entrada.value = valor;
        campo.append(etiqueta, entrada);
        campos.appendChild(campo);
        return entrada;
    }

    nuevaCarpeta() {
        let nombre = null;
        this.abrirVentana(idioma.texto("galeria.nueva_carpeta"), idioma.texto("comun.guardar"), (campos) => {
            nombre = this.campoNombre(campos);
        }, () => this.datosGaleria.carpeta("crear", {
            ronda: this.ruta.ronda,
            padre: this.ruta.carpeta ?? "",
            nombre: nombre.value
        }));
    }

    renombrarCarpeta() {
        let nombre = null;
        const actual = this.carpetaActual();
        this.abrirVentana(idioma.texto("galeria.renombrar_carpeta"), idioma.texto("comun.guardar"), (campos) => {
            nombre = this.campoNombre(campos, actual.nombre);
        }, () => this.datosGaleria.carpeta("renombrar", {id: actual.id, nombre: nombre.value}));
    }

    // A otra carpeta del Drive de la misma ronda (o a su raíz); no dentro de sí misma.
    moverCarpeta() {
        const actual = this.carpetaActual();
        let selector = null;
        this.abrirVentana(idioma.texto("galeria.mover_carpeta"), idioma.texto("galeria.mover"), (campos) => {
            const campo = document.createElement("div");
            campo.className = "campo";
            const etiqueta = document.createElement("label");
            etiqueta.textContent = idioma.texto("galeria.campo_carpeta");
            etiqueta.htmlFor = "galeria-mover-carpeta";
            selector = document.createElement("select");
            selector.id = "galeria-mover-carpeta";
            selector.required = true;
            const raiz = document.createElement("option");
            raiz.value = "0";
            raiz.textContent = idioma.texto("galeria.raiz_drive");
            selector.appendChild(raiz);
            const propias = new Set(IngeriarDatosGaleria.carpetasEnLista({drive: {carpetas: [actual]}}).map((c) => c.id));
            IngeriarDatosGaleria.carpetasEnLista(this.rondaActual())
                .filter((carpeta) => !propias.has(carpeta.id))
                .forEach((carpeta) => {
                    const opcion = document.createElement("option");
                    opcion.value = String(carpeta.id);
                    opcion.textContent = "\u00a0\u00a0".repeat(carpeta.nivel) + carpeta.nombre;
                    selector.appendChild(opcion);
                });
            const madre = IngeriarDatosGaleria.rutaCarpeta(this.rondaActual(), actual.id).at(-2);
            selector.value = String(madre ? madre.id : 0);
            campo.append(etiqueta, selector);
            campos.appendChild(campo);
        }, () => this.datosGaleria.carpeta("mover", {id: actual.id, padre: selector.value === "0" ? "" : selector.value}));
    }

    borrarCarpeta() {
        const actual = this.carpetaActual();
        if (!confirm(idioma.texto("galeria.confirmar_borrar_carpeta", {nombre: actual.nombre}))) {
            return;
        }
        const madre = IngeriarDatosGaleria.rutaCarpeta(this.rondaActual(), actual.id).at(-2);
        this.datosGaleria.carpeta("borrar", {id: actual.id})
            .then(() => {
                this.ruta.carpeta = madre ? madre.id : null;
                return this.cargar();
            })
            .catch((error) => alert(error.message));
    }

    cerrarModal() {
        document.querySelector("#modal-formulario").hidden = true;
        document.querySelector("#contenedor-formulario").replaceChildren();
        document.body.classList.remove("modal-abierto");
    }

    // «12/03/2026» en castellano; el formato sigue al idioma (E-36).
    formatearFecha(fecha) {
        return idioma.fecha(String(fecha).substring(0, 10), {day: "2-digit", month: "2-digit", year: "numeric"});
    }

    textoFotos(cantidad) {
        return idioma.texto("galeria.fotos", {n: cantidad});
    }
}
