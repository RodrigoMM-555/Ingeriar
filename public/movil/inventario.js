// E-51: pantallas del inventario en la interfaz móvil. Sin tablas ni plano: el árbol de
// ubicaciones se recorre por niveles (una pantalla por ubicación, Atrás sube un nivel), con
// un buscador que dice dónde está cada cosa, la ficha de cada material y las listas de
// material agrupadas por ubicación para recogerlas en el trastero. Los formularios (material,
// ubicación, mover) son los del escritorio (IngeriarInventario con «alCambiar»), a pantalla
// completa. Los datos y los cálculos vienen de IngeriarDatosInventario.
class IngeriarMovilInventario {
    constructor({movil, datosInventario, formularios}) {
        this.movil = movil;
        this.datos = datosInventario;
        this.formularios = formularios;
        this.pestana = "material";
        this.busqueda = "";
        // Listas con cambios sin guardar, por id («nueva» para una lista sin guardar aún).
        // Siguen ahí al volver con Atrás, hasta que se guardan o se descartan.
        this.borradores = new Map();
        // Al volver a la aplicación desde otra, una lista abierta se vuelve a pedir para ver
        // lo que han marcado los demás.
        document.addEventListener("visibilitychange", () => {
            if (document.visibilityState === "visible" && this.movil.pantallaActual()?.lista) {
                this.movil.repintar();
            }
        });
    }

    // ---------- Inicio del inventario ----------

    pintarInicio(zona) {
        const cuerpo = this.movil.crear("div", "cuerpo-inventario-movil");
        zona.appendChild(this.movil.opciones([
            ["material", idioma.texto("inventario.material_ubicaciones")],
            ["listas", idioma.texto("inventario.listas_material")]
        ], this.pestana, (pestana) => {
            this.pestana = pestana;
            pintar();
        }));
        zona.appendChild(cuerpo);
        const pintar = () => {
            cuerpo.replaceChildren();
            if (this.pestana === "listas") {
                this.pintarListas(cuerpo);
            } else {
                this.pintarRaiz(cuerpo);
            }
        };
        this.movil.mensaje(cuerpo, idioma.texto("movil.cargando"));
        this.datos.cargar()
            .then(pintar)
            .catch((error) => {
                cuerpo.replaceChildren();
                this.movil.mensaje(cuerpo, error.message, "aviso-error");
            });
    }

    // Primer nivel: buscador y ubicaciones principales. Al escribir, los resultados
    // sustituyen a las ubicaciones.
    pintarRaiz(zona) {
        const buscador = document.createElement("input");
        buscador.type = "search";
        buscador.className = "buscador-movil";
        buscador.value = this.busqueda;
        buscador.placeholder = idioma.texto("inventario.buscar_material");
        buscador.setAttribute("aria-label", idioma.texto("inventario.buscar_material_aria"));
        const resultados = this.movil.crear("div", "resultados-inventario-movil");
        const pintar = () => {
            resultados.replaceChildren();
            if (this.busqueda.trim()) {
                this.pintarResultados(resultados);
                return;
            }
            const raices = this.datos.hijas(null);
            if (!raices.length) {
                this.movil.mensaje(resultados, idioma.texto("inventario.empieza"));
            }
            resultados.appendChild(this.listaUbicaciones(raices));
        };
        buscador.addEventListener("input", () => {
            this.busqueda = buscador.value;
            pintar();
        });
        zona.append(buscador, resultados, this.botones([
            [idioma.texto("inventario.anadir_ubicacion"), () => this.formularios.formularioUbicacion(null, null), "boton-crear"],
            [idioma.texto("inventario.anadir_material"), () => this.nuevoMaterial(null), "boton-crear"]
        ]));
        pintar();
    }

    // Resultados de la búsqueda: cada material con su total y dónde está cada parte.
    pintarResultados(zona) {
        const materiales = this.datos.buscar(this.busqueda);
        if (!materiales.length) {
            this.movil.mensaje(zona, idioma.texto("inventario.sin_coincidencias"));
            return;
        }
        const lista = this.movil.crear("div", "lista-movil");
        materiales.forEach((material) => lista.appendChild(this.filaMaterial(material, null)));
        zona.appendChild(lista);
    }

    listaUbicaciones(ubicaciones) {
        const lista = this.movil.crear("div", "lista-movil");
        ubicaciones.forEach((ubicacion) => {
            const contenido = this.datos.contenido(ubicacion.id);
            const detalle = [
                contenido.ubicaciones ? idioma.texto("movil.ubicaciones_n", {n: contenido.ubicaciones}) : null,
                idioma.texto("inventario.materiales", {n: contenido.materiales})
            ].filter(Boolean).join(" · ");
            lista.appendChild(this.movil.fila(ubicacion.nombre, detalle,
                () => this.abrirUbicacion(ubicacion.id), "fila-ubicacion-movil"));
        });
        return lista;
    }

    // Fila de un material. En una ubicación dice cuánto hay ahí; en la búsqueda, el total y,
    // en una línea cada uno, los sitios donde está.
    filaMaterial(material, ubicacionId, cantidad = null) {
        if (ubicacionId) {
            return this.movil.fila(material.nombre, [cantidad + " " + material.unidad, material.notas].filter(Boolean).join(" · "),
                () => this.abrirMaterial(material.id), "fila-material-movil");
        }
        const fila = this.movil.fila(material.nombre, idioma.texto("movil.en_total", {n: this.datos.total(material) + " " + material.unidad}),
            () => this.abrirMaterial(material.id), "fila-material-movil");
        const textos = fila.querySelector(".textos-fila-movil");
        this.datos.existencias(material).forEach((existencia) => textos.appendChild(this.movil.crear("span",
            "detalle-fila-movil sitio-material-movil", this.datos.ruta(existencia.ubicacion) + ": " + existencia.cantidad)));
        return fila;
    }

    // Fila de botones de acción, todos del mismo ancho.
    botones(lista) {
        const grupo = this.movil.crear("div", "botones-inventario-movil");
        lista.forEach(([texto, alPulsar, clase = "boton-cancelar"]) => grupo.appendChild(this.movil.boton(texto, clase, alPulsar)));
        return grupo;
    }

    nuevoMaterial(ubicacionId) {
        // El formulario de escritorio propone la ubicación del filtro para la primera fila.
        this.formularios.filtroUbicacion = ubicacionId;
        this.formularios.formularioMaterial(null);
    }

    // ---------- Una ubicación ----------

    abrirUbicacion(id) {
        this.movil.abrir({
            titulo: () => this.datos.ubicacion(id)?.nombre || idioma.texto("inventario.ubicacion"),
            pintar: (zona) => this.pintarUbicacion(zona, id)
        });
    }

    // Ruta, lo que tiene dentro y el material que hay justo aquí.
    pintarUbicacion(zona, id) {
        const ubicacion = this.datos.ubicacion(id);
        if (!ubicacion) {
            // Se ha borrado (desde aquí o desde otro sitio): se vuelve al nivel de arriba.
            this.movil.mensaje(zona, idioma.texto("inventario.ubicacion_borrada"));
            return;
        }
        zona.appendChild(this.movil.crear("p", "detalle-fila-movil ruta-inventario-movil", this.datos.ruta(id)));
        const hijas = this.datos.hijas(id);
        if (hijas.length) {
            zona.append(this.movil.titulo(idioma.texto("inventario.ubicaciones")), this.listaUbicaciones(hijas));
        }
        const materiales = this.datos.materialesEn(id);
        zona.appendChild(this.movil.titulo(idioma.texto("movil.material_aqui")));
        if (materiales.length) {
            const lista = this.movil.crear("div", "lista-movil");
            materiales.forEach(({material, cantidad}) => lista.appendChild(this.filaMaterial(material, id, cantidad)));
            zona.appendChild(lista);
        } else {
            this.movil.mensaje(zona, idioma.texto("inventario.vacia"));
        }
        zona.appendChild(this.botones([
            [idioma.texto("inventario.anadir_material"), () => this.nuevoMaterial(id), "boton-crear"],
            [idioma.texto("inventario.anadir_ubicacion"), () => this.formularios.formularioUbicacion(null, id), "boton-crear"],
            [idioma.texto("comun.editar"), () => this.formularios.formularioUbicacion(ubicacion, ubicacion.padre), "boton-editar"],
            [idioma.texto("comun.borrar"), () => this.borrarUbicacion(ubicacion), "boton-borrar"]
        ]));
    }

    borrarUbicacion(ubicacion) {
        if (!confirm(idioma.texto("inventario.confirmar_borrar_ubicacion", {ruta: this.datos.ruta(ubicacion.id)}))) {
            return;
        }
        this.datos.enviar("borrar_ubicacion", {id: ubicacion.id})
            .then(() => window.history.back())
            .catch((error) => alert(error.message));
    }

    // ---------- Ficha de un material ----------

    abrirMaterial(id) {
        this.movil.abrir({
            titulo: () => this.datos.material(id)?.nombre || idioma.texto("inventario.columna_material"),
            pintar: (zona) => this.pintarMaterial(zona, id)
        });
    }

    pintarMaterial(zona, id) {
        const material = this.datos.material(id);
        if (!material) {
            this.movil.mensaje(zona, idioma.texto("inventario.ya_no_esta"));
            return;
        }
        const cabecera = this.movil.crear("div", "cabecera-material-movil vista-superficie");
        cabecera.append(
            this.movil.crear("span", "etiqueta-tarjeta-movil", idioma.texto("inventario.columna_total")),
            this.movil.crear("strong", "valor-tarjeta-movil", this.datos.total(material) + " " + material.unidad)
        );
        if (material.notas) {
            cabecera.appendChild(this.movil.crear("p", "detalle-fila-movil", material.notas));
        }
        zona.append(cabecera, this.movil.titulo(idioma.texto("inventario.columna_donde")));

        // Cada sitio: la ruta con lo que hay (abre la ubicación) y «Mover» al lado.
        const existencias = this.datos.existencias(material);
        if (!existencias.length) {
            this.movil.mensaje(zona, idioma.texto("inventario.sin_existencias"));
        }
        const lista = this.movil.crear("div", "lista-movil");
        existencias.forEach((existencia) => {
            const fila = this.movil.crear("div", "fila-existencia-movil");
            const ruta = this.datos.ruta(existencia.ubicacion);
            fila.append(
                this.movil.fila(ruta, existencia.cantidad + " " + material.unidad, () => this.abrirUbicacion(existencia.ubicacion)),
                this.botonMover(material, existencia.ubicacion, ruta)
            );
            lista.appendChild(fila);
        });
        zona.appendChild(lista);
        zona.appendChild(this.botones([
            [idioma.texto("comun.editar"), () => this.formularios.formularioMaterial(material), "boton-editar"],
            [idioma.texto("comun.borrar"), () => this.borrarMaterial(material), "boton-borrar"]
        ]));
    }

    botonMover(material, origen, ruta) {
        const boton = this.movil.boton("⇄", "boton-cancelar boton-mover-movil",
            () => this.formularios.moverConSelector(material, origen));
        const etiqueta = idioma.texto("inventario.mover_a_otra", {nombre: material.nombre, ruta});
        boton.setAttribute("aria-label", etiqueta);
        boton.title = etiqueta;
        return boton;
    }

    borrarMaterial(material) {
        if (!confirm(idioma.texto("inventario.confirmar_borrar_material", {nombre: material.nombre}))) {
            return;
        }
        this.datos.enviar("borrar_material", {id: material.id})
            .then(() => window.history.back())
            .catch((error) => alert(error.message));
    }

    // ---------- Listas de material ----------

    pintarListas(zona) {
        [[false, "inventario.listas", "inventario.sin_listas"], [true, "inventario.plantillas", "inventario.sin_plantillas"]]
            .forEach(([esPlantilla, titulo, vacio]) => {
                zona.appendChild(this.movil.titulo(idioma.texto(titulo)));
                const listas = this.datos.listasDe(esPlantilla);
                if (!listas.length) {
                    this.movil.mensaje(zona, idioma.texto(vacio));
                }
                const filas = this.movil.crear("div", "lista-movil");
                listas.forEach((lista) => filas.appendChild(this.movil.fila(
                    lista.nombre,
                    [idioma.texto("inventario.materiales", {n: lista.lineas.length + lista.compras.length}),
                        !esPlantilla && this.datos.enRecogida(lista)
                            ? idioma.texto("inventario.recogido", this.datos.progreso(this.datos.copiaDeTrabajo(lista))) : null,
                        this.borradores.has(lista.id) ? idioma.texto("movil.sin_guardar") : null].filter(Boolean).join(" · "),
                    () => this.abrirLista(lista.id)
                )));
                zona.appendChild(filas);
                if (!esPlantilla) {
                    zona.appendChild(this.botones([[idioma.texto("inventario.nueva_lista"), () => this.editarLista("nueva"), "boton-crear"]]));
                }
            });
    }

    // La lista con la que se trabaja: el borrador si hay cambios sin guardar o, si no, una
    // copia de la guardada con el reparto recalculado.
    listaDeTrabajo(id) {
        if (this.borradores.has(id)) {
            return this.borradores.get(id);
        }
        if (id === "nueva") {
            return {id: null, nombre: "", es_plantilla: false, origen: null, lineas: [], compras: []};
        }
        const guardada = this.datos.lista(id);
        return guardada ? this.datos.copiaDeTrabajo(guardada) : null;
    }

    abrirLista(id) {
        this.movil.abrir({
            titulo: () => this.datos.lista(id)?.nombre || idioma.texto("inventario.lista_material"),
            lista: true,
            pintar: (zona) => this.pintarLista(zona, id)
        });
    }

    // Al entrar se vuelve a pedir la lista, para ver lo que han marcado los demás.
    pintarLista(zona, id) {
        if (id === "nueva" || this.borradores.has(id)) {
            this.pintarContenidoLista(zona, id);
            return;
        }
        this.movil.mensaje(zona, idioma.texto("movil.cargando"));
        this.datos.cargar()
            .then(() => {
                zona.replaceChildren();
                this.pintarContenidoLista(zona, id);
            })
            .catch((error) => {
                zona.replaceChildren();
                this.movil.mensaje(zona, error.message, "aviso-error");
            });
    }

    // Para recoger: el progreso, qué coger agrupado por ubicación y qué hay que comprar. En
    // una lista de una salida cada fila se marca al tocarla (se guarda al momento, E-51).
    pintarContenidoLista(zona, id) {
        const lista = this.listaDeTrabajo(id);
        if (!lista) {
            this.movil.mensaje(zona, idioma.texto("inventario.ubicacion_borrada"));
            return;
        }
        const borrador = this.borradores.has(id);
        // Se marca sobre la lista guardada: con cambios sin guardar, antes hay que guardarlos.
        const marcable = Boolean(lista.id) && !lista.es_plantilla && !borrador;
        if (borrador) {
            zona.appendChild(this.avisoBorrador(id));
        }
        if (lista.es_plantilla) {
            zona.appendChild(this.movil.crear("p", "detalle-fila-movil", idioma.texto("movil.plantilla_sin_marcas")));
        } else if (lista.id) {
            zona.appendChild(this.barraProgreso(lista));
        }
        const repintar = () => {
            zona.replaceChildren();
            this.pintarContenidoLista(zona, id);
        };
        const fila = (nombre, detalle, cantidad, clave) => marcable
            ? this.filaMarcable(lista, nombre, detalle, cantidad, clave, repintar)
            : this.filaCantidad(nombre, detalle, cantidad);

        zona.appendChild(this.movil.titulo(idioma.texto("inventario.hay_que_coger")));
        const grupos = this.datos.porUbicacion(lista);
        if (!grupos.length) {
            this.movil.mensaje(zona, idioma.texto("inventario.nada_inventario"));
        }
        grupos.forEach((grupo) => {
            const tarjeta = this.movil.crear("section", "tarjeta-movil grupo-coger-movil vista-superficie");
            tarjeta.appendChild(this.movil.crear("h3", "ruta-coger-movil", grupo.ruta));
            grupo.cosas.forEach((cosa) => tarjeta.appendChild(fila(cosa.nombre, null, cosa.cantidad,
                this.datos.claveCoger(cosa.material, grupo.ubicacion))));
            zona.appendChild(tarjeta);
        });
        zona.appendChild(this.movil.titulo(idioma.texto("inventario.hay_que_comprar")));
        const compras = this.datos.compras(lista);
        if (!compras.length) {
            this.movil.mensaje(zona, idioma.texto("inventario.nada_comprar"));
        } else {
            const tarjeta = this.movil.crear("section", "tarjeta-movil grupo-coger-movil vista-superficie");
            compras.forEach((compra) => tarjeta.appendChild(fila(compra.nombre, compra.motivo, compra.cantidad,
                this.datos.claveComprar(compra))));
            zona.appendChild(tarjeta);
        }

        const acciones = [[idioma.texto("movil.editar_lista"), () => this.editarLista(id), "boton-editar"]];
        if (lista.es_plantilla && lista.id) {
            acciones.push([idioma.texto("inventario.usar_salida"), () => this.usarPlantilla(lista), "boton-crear"]);
        }
        if (lista.id && !lista.es_plantilla && !borrador) {
            acciones.push([idioma.texto("inventario.guardar_plantilla"), () => this.guardarComoPlantilla(lista)]);
        }
        acciones.push([idioma.texto("movil.imprimir"), () => this.imprimir(lista), "boton-descargar"]);
        if (pwa.puedeCompartir) {
            acciones.push([idioma.texto("pwa.compartir"), () => this.compartir(lista), "boton-descargar"]);
        }
        if (lista.id) {
            acciones.push([idioma.texto("comun.borrar"), () => this.borrarLista(lista), "boton-borrar"]);
        }
        zona.appendChild(this.botones(acciones));
    }

    // «Recogido 12 de 30» con una barra.
    barraProgreso(lista) {
        const {hechas, total} = this.datos.progreso(lista);
        const caja = this.movil.crear("div", "progreso-lista-movil vista-superficie");
        const barra = this.movil.crear("span", "pista-progreso-movil");
        const relleno = this.movil.crear("span", "relleno-progreso-movil");
        relleno.style.width = (total ? Math.round(hechas * 100 / total) : 0) + "%";
        barra.appendChild(relleno);
        barra.setAttribute("aria-hidden", "true");
        caja.append(this.movil.crear("strong", null, idioma.texto("inventario.recogido", {hechas, total})), barra);
        return caja;
    }

    // Nombre (y detalle) a la izquierda y la cantidad a la derecha, en la misma rejilla.
    filaCantidad(nombre, detalle, cantidad) {
        const fila = this.movil.crear("div", "fila-cantidad-movil");
        const textos = this.movil.crear("span", "textos-fila-movil");
        textos.appendChild(this.movil.crear("span", null, nombre));
        if (detalle) {
            textos.appendChild(this.movil.crear("span", "detalle-fila-movil", detalle));
        }
        fila.append(textos, this.movil.crear("strong", "cantidad-movil", String(cantidad)));
        return fila;
    }

    // La misma fila con una casilla delante: toda la fila es su etiqueta, así se marca
    // tocando en cualquier sitio. Marcada, sale tachada y con quién la marcó.
    filaMarcable(lista, nombre, detalle, cantidad, clave, alTerminar) {
        const marca = this.datos.marca(lista, clave);
        const fila = this.movil.crear("label", "fila-cantidad-movil fila-marcable-movil" + (marca ? " marcada-movil" : ""));
        const casilla = document.createElement("input");
        casilla.type = "checkbox";
        casilla.checked = Boolean(marca);
        const textos = this.movil.crear("span", "textos-fila-movil");
        textos.appendChild(this.movil.crear("span", "nombre-marcable-movil", nombre));
        const detalles = [detalle, marca ? idioma.texto("inventario.marcado_por", {nombre: marca.por}) : null].filter(Boolean);
        if (detalles.length) {
            textos.appendChild(this.movil.crear("span", "detalle-fila-movil", detalles.join(" · ")));
        }
        casilla.addEventListener("change", () => {
            casilla.disabled = true;
            this.datos.marcar(lista, clave, casilla.checked)
                .then(() => pwa.vibrar(15))
                .catch((error) => alert(error.message))
                .finally(alTerminar);
        });
        fila.append(casilla, textos, this.movil.crear("strong", "cantidad-movil", String(cantidad)));
        return fila;
    }

    // El documento para imprimir o guardar en PDF es el del escritorio (con las marcas). En
    // el teléfono se abre en una pestaña propia que pide imprimir al cargarse: imprimir un
    // marco oculto no funciona igual en todos los navegadores del móvil.
    imprimir(lista) {
        this.formularios.lista = lista;
        const documento = IngeriarExportacion.documentoInforme(this.formularios.informeLista())
            .replace("</body>", "<script>addEventListener(\"load\", () => print());</script></body>");
        const direccion = URL.createObjectURL(new Blob([documento], {type: "text/html;charset=utf-8"}));
        window.open(direccion, "_blank");
        setTimeout(() => URL.revokeObjectURL(direccion), 60000);
    }

    // E-19: la lista en texto, para mandarla por el menú «Compartir» del teléfono: qué coger en
    // cada ubicación y qué comprar. Lo recogido lleva una marca.
    compartir(lista) {
        const linea = (nombre, cantidad, clave) => (lista.es_plantilla || !this.datos.marca(lista, clave) ? "- " : "✓ ") +
            cantidad + " × " + nombre;
        const partes = [lista.nombre || idioma.texto("inventario.lista_material"), "",
            idioma.texto("inventario.hay_que_coger")];
        this.datos.porUbicacion(lista).forEach((grupo) => {
            partes.push(grupo.ruta);
            grupo.cosas.forEach((cosa) => partes.push(linea(cosa.nombre, cosa.cantidad,
                this.datos.claveCoger(cosa.material, grupo.ubicacion))));
        });
        const compras = this.datos.compras(lista);
        if (compras.length) {
            partes.push("", idioma.texto("inventario.hay_que_comprar"));
            compras.forEach((compra) => partes.push(linea(compra.nombre, compra.cantidad, this.datos.claveComprar(compra))));
        }
        pwa.compartir(lista.nombre, partes.join("\n"));
    }

    guardarComoPlantilla(lista) {
        const nombre = prompt(idioma.texto("inventario.nombre_plantilla"), lista.nombre);
        if (!nombre) {
            return;
        }
        this.datos.enviar("copiar_lista", {id: lista.id, nombre, es_plantilla: true})
            .then((respuesta) => this.abrirLista(respuesta.id))
            .catch((error) => alert(error.message));
    }

    avisoBorrador(id) {
        const aviso = this.movil.crear("div", "aviso-borrador-movil");
        aviso.append(
            this.movil.crear("p", "aviso-movil", idioma.texto("movil.cambios_sin_guardar")),
            this.botones([
                [idioma.texto("comun.guardar"), () => this.guardarLista(id), "boton-crear"],
                [idioma.texto("movil.descartar"), () => {
                    this.borradores.delete(id);
                    this.movil.repintar();
                }]
            ])
        );
        return aviso;
    }

    // ---------- Editar una lista ----------

    editarLista(id) {
        this.movil.abrir({
            titulo: idioma.texto(id === "nueva" ? "movil.nueva_lista" : "movil.editar_lista"),
            editor: true,
            pintar: (zona) => this.pintarEditor(zona, id)
        });
    }

    // Nombre, añadir material (del inventario o no) y lo que se necesita de cada cosa. Cada
    // cambio va al borrador; «Guardar» lo envía y vuelve atrás.
    pintarEditor(zona, id) {
        const lista = this.listaDeTrabajo(id);
        if (!lista) {
            this.movil.mensaje(zona, idioma.texto("inventario.ubicacion_borrada"));
            return;
        }
        const cambiado = () => this.borradores.set(id, lista);

        const nombre = document.createElement("input");
        nombre.type = "text";
        nombre.className = "buscador-movil";
        nombre.value = lista.nombre;
        nombre.placeholder = idioma.texto("inventario.nombre_lista");
        nombre.setAttribute("aria-label", idioma.texto("inventario.nombre_lista"));
        nombre.addEventListener("input", () => {
            lista.nombre = nombre.value;
            cambiado();
        });
        zona.append(nombre, this.formularioAnadir(lista, () => {
            cambiado();
            this.movil.repintar();
        }));

        zona.appendChild(this.movil.titulo(idioma.texto("inventario.lo_que_necesitamos")));
        if (!lista.lineas.length && !lista.compras.length) {
            this.movil.mensaje(zona, idioma.texto("movil.lista_vacia"));
        }
        const filas = this.movil.crear("div", "lista-movil");
        const fila = (texto, nota, valor, alCambiar, alQuitar) => {
            const elemento = this.movil.crear("div", "fila-necesidad-movil vista-superficie");
            const textos = this.movil.crear("span", "textos-fila-movil");
            textos.appendChild(this.movil.crear("strong", null, texto));
            if (nota) {
                textos.appendChild(this.movil.crear("span", "detalle-fila-movil", nota));
            }
            const numero = document.createElement("input");
            numero.type = "number";
            numero.min = 0;
            numero.step = 1;
            numero.inputMode = "numeric";
            numero.value = valor;
            numero.className = "cantidad-necesidad-movil";
            numero.setAttribute("aria-label", idioma.texto("inventario.necesarios_de", {nombre: texto}));
            numero.addEventListener("input", () => {
                alCambiar(Math.max(0, parseInt(numero.value, 10) || 0));
                cambiado();
            });
            const quitar = iconos.ponerEn(this.movil.boton("", "boton-borrar boton-quitar-movil", () => {
                alQuitar();
                cambiado();
                this.movil.repintar();
            }), "cerrar");
            quitar.setAttribute("aria-label", idioma.texto("inventario.quitar_de_lista", {nombre: texto}));
            elemento.append(textos, numero, quitar);
            return elemento;
        };
        lista.lineas.forEach((linea, indice) => filas.appendChild(fila(linea.nombre,
            this.datos.material(linea.material) ? null : idioma.texto("inventario.ya_no_esta"),
            linea.necesarios, (valor) => {
                linea.necesarios = valor;
                this.datos.repartir(linea);
            }, () => lista.lineas.splice(indice, 1))));
        lista.compras.forEach((compra, indice) => filas.appendChild(fila(compra.nombre, idioma.texto("inventario.no_esta"),
            compra.cantidad, (valor) => {
                compra.cantidad = valor;
            }, () => lista.compras.splice(indice, 1))));
        zona.append(filas, this.botones([
            [idioma.texto("comun.guardar"), () => this.guardarLista(id), "boton-crear"]
        ]));
    }

    // Añadir escribiendo, con sugerencias del inventario: si el nombre es de un material se
    // reparte; si no, va a «Hay que comprar». Si ya estaba, se suma.
    formularioAnadir(lista, alAnadir) {
        const formulario = this.movil.crear("form", "anadir-lista-movil");
        const nombre = document.createElement("input");
        nombre.type = "text";
        nombre.placeholder = idioma.texto("inventario.material_necesario");
        nombre.setAttribute("aria-label", idioma.texto("inventario.material_necesario_aria"));
        nombre.setAttribute("list", "materiales-inventario-movil");
        const sugerencias = document.createElement("datalist");
        sugerencias.id = "materiales-inventario-movil";
        this.datos.inventario.materiales.map((material) => material.nombre)
            .sort((a, b) => a.localeCompare(b, idioma.local()))
            .forEach((texto) => {
                const opcion = document.createElement("option");
                opcion.value = texto;
                sugerencias.appendChild(opcion);
            });
        const cantidad = document.createElement("input");
        cantidad.type = "number";
        cantidad.min = 1;
        cantidad.step = 1;
        cantidad.inputMode = "numeric";
        cantidad.value = 1;
        cantidad.setAttribute("aria-label", idioma.texto("inventario.cuantos"));
        const anadir = this.movil.crear("button", "boton boton-crear", idioma.texto("inventario.anadir"));
        anadir.type = "submit";
        formulario.append(nombre, sugerencias, cantidad, anadir);
        formulario.addEventListener("submit", (envio) => {
            envio.preventDefault();
            const texto = nombre.value.trim();
            const numero = Math.max(1, parseInt(cantidad.value, 10) || 0);
            if (!texto) {
                nombre.focus();
                return;
            }
            const minusculas = texto.toLowerCase();
            const material = this.datos.inventario.materiales.find((elemento) => elemento.nombre.toLowerCase() === minusculas);
            if (material) {
                this.datos.necesitar(lista, material, Number(this.datos.lineaDe(lista, material.id)?.necesarios || 0) + numero);
            } else {
                const compra = lista.compras.find((elemento) => elemento.nombre.toLowerCase() === minusculas);
                if (compra) {
                    compra.cantidad = Number(compra.cantidad) + numero;
                } else {
                    lista.compras.push({nombre: texto, cantidad: numero});
                }
            }
            alAnadir();
        });
        return formulario;
    }

    guardarLista(id) {
        const lista = this.listaDeTrabajo(id);
        if (!lista.nombre.trim()) {
            alert(idioma.texto("inventario.pon_nombre"));
            return;
        }
        this.datos.enviar("guardar_lista", lista)
            .then(() => {
                this.borradores.delete(id);
                // Desde el editor se vuelve a la lista (o a las listas, si era nueva); desde el
                // aviso de la lista, se repinta.
                if (this.movil.pantallaActual()?.editor) {
                    window.history.back();
                } else {
                    this.movil.repintar();
                }
            })
            .catch((error) => alert(error.message));
    }

    usarPlantilla(plantilla) {
        const nombre = prompt(idioma.texto("inventario.nombre_lista_ejemplo"), plantilla.nombre + " " + new Date().getFullYear());
        if (!nombre) {
            return;
        }
        this.datos.enviar("copiar_lista", {id: plantilla.id, nombre, es_plantilla: false})
            .then((respuesta) => this.abrirLista(respuesta.id))
            .catch((error) => alert(error.message));
    }

    borrarLista(lista) {
        if (!confirm(idioma.texto("inventario.confirmar_borrar_lista", {nombre: lista.nombre}))) {
            return;
        }
        this.datos.enviar("borrar_lista", {id: lista.id})
            .then(() => {
                this.borradores.delete(lista.id);
                window.history.back();
            })
            .catch((error) => alert(error.message));
    }
}
