// E-75: apartados de las reuniones. Los que salen siempre se cambian en Configuración; desde una reunión
// solo se cambian los suyos: los propios y cuáles de los de siempre no salen en ella.
// Usa las piezas de nucleo/reuniones.js.
class IngeriarApartadosReunion {
    constructor(piezas) {
        this.piezas = piezas;
        this.datos = piezas.datos;
    }

    // detalle: lo que se lee debajo del nombre. Lo que falte no sale.
    crearFila(apartado, comisiones, detalle, botones) {
        const {piezas} = this;
        const fila = piezas.crear("li", "fila-apartado");
        const textos = piezas.crear("div", "textos-apartado");
        textos.appendChild(piezas.crear("strong", "", apartado.nombre));
        const comision = comisiones.find((opcion) => opcion.codigo === apartado.comision)?.nombre;
        const pie = [comision && idioma.texto("reuniones.de_comision", {nombre: comision}), detalle].filter(Boolean).join(" · ");
        if (pie) {
            textos.appendChild(piezas.crear("span", "pie-punto", pie));
        }
        fila.append(textos, ...botones);
        return fila;
    }

    botonesEditar(apartado, editar, despues) {
        const {piezas} = this;
        return [
            piezas.botonIcono("editar", idioma.texto("reuniones.editar_a", {nombre: apartado.nombre}), editar),
            piezas.botonIcono("borrar", idioma.texto("reuniones.borrar_a", {nombre: apartado.nombre}), () =>
                piezas.confirmarYEnviar(idioma.texto("reuniones.confirmar_borrar_apartado", {nombre: apartado.nombre}),
                    "borrar_apartado", {id: apartado.id}, despues))
        ];
    }

    // ---------- Los de una reunión ----------

    // Cada cambio se guarda solo; al cerrar la ventana la pantalla ya está al día.
    ventana() {
        const {piezas, datos} = this;
        const {reunion, apartados, comisiones} = datos;
        const ventana = piezas.abrirVentana(idioma.texto("reuniones.apartados_reunion"), "div");
        const recargar = () => Promise.resolve(piezas.alCambiar()).then(() => datos.cargarReunion()).then(() => this.ventana());
        const formulario = (apartado) => this.formulario({apartado, comisiones, reunion: reunion.id,
            alGuardar: recargar, alCancelar: () => this.ventana()});
        const lista = piezas.crear("ul", "lista-apartados");
        apartados.forEach((apartado) => {
            if (apartado.reunion !== null) {
                lista.appendChild(this.crearFila(apartado, comisiones, idioma.texto("reuniones.solo_esta"),
                    this.botonesEditar(apartado, () => formulario(apartado), recargar)));
                return;
            }
            const boton = piezas.botonIcono(apartado.quitado ? "devolver" : "cerrar",
                idioma.texto(apartado.quitado ? "reuniones.poner_apartado" : "reuniones.quitar_apartado", {nombre: apartado.nombre}), () => {
                    boton.disabled = true;
                    datos.enviar("quitar_apartado", {id: apartado.id, reunion: reunion.id, quitar: !apartado.quitado})
                        .catch((error) => alert(error.message)).then(recargar)
                        .then(() => document.querySelector(`#modal-formulario [data-apartado="${apartado.id}"] button`)?.focus());
                });
            const fila = this.crearFila(apartado, comisiones, apartado.quitado && idioma.texto("reuniones.apartado_quitado"), [boton]);
            fila.dataset.apartado = apartado.id;
            fila.classList.toggle("apartado-quitado", apartado.quitado);
            lista.appendChild(fila);
        });
        const acciones = piezas.crear("div", "acciones-formulario");
        acciones.append(
            piezas.boton(idioma.texto("reuniones.nuevo_apartado"), "boton-crear", () => formulario(null)),
            piezas.boton(idioma.texto("comun.cerrar"), "boton-cancelar", () => piezas.cerrarVentana())
        );
        ventana.append(piezas.crear("p", "ayuda-reuniones", idioma.texto("reuniones.apartados_ayuda")), lista, acciones);
    }

    // reunion: de cuál es el apartado nuevo; null, de todas.
    formulario({apartado, comisiones, reunion, alGuardar, alCancelar}) {
        const {piezas} = this;
        const formulario = piezas.abrirVentana(idioma.texto(apartado ? "reuniones.editar_apartado" : "reuniones.nuevo_apartado"));
        const nombre = piezas.campo(formulario, idioma.texto("reuniones.nombre_apartado"),
            piezas.entrada("text", {required: true, maxLength: 100}), apartado?.nombre);
        const opciones = comisiones.map((comision) => [comision.codigo, comision.nombre]);
        // Una comisión desactivada no está en la lista: se mantiene hasta que se elija otra.
        if (apartado?.comision && !opciones.some(([codigo]) => codigo === apartado.comision)) {
            opciones.push([apartado.comision, apartado.comision]);
        }
        const comision = piezas.campo(formulario, idioma.texto("reuniones.comision"),
            piezas.selector([["", idioma.texto("configuracion.sin_comision")], ...opciones]), apartado?.comision);
        piezas.alGuardar(formulario, () => this.datos.enviar("guardar_apartado",
            {id: apartado?.id, nombre: nombre.value, comision: comision.value, reunion}), alGuardar, alCancelar);
        nombre.focus();
    }

    // ---------- Los que salen siempre, en Configuración ----------

    // Rellena la caja y la pone al día después de cada cambio.
    pintarBase(caja) {
        const {piezas, datos} = this;
        return datos.apartadosBase().then(({apartados, comisiones}) => {
            const recargar = () => {
                piezas.cerrarVentana();
                return this.pintarBase(caja);
            };
            const formulario = (apartado) => this.formulario({apartado, comisiones, reunion: null,
                alGuardar: recargar, alCancelar: () => piezas.cerrarVentana()});
            const lista = piezas.crear("ul", "lista-apartados");
            apartados.forEach((apartado, indice) => {
                const mover = [["subir", -1], ["bajar", 1]].map(([icono, salto]) => {
                    const boton = piezas.botonIcono(icono, idioma.texto("configuracion." + icono, {nombre: apartado.nombre}), () => {
                        boton.disabled = true;
                        const ids = apartados.map((otro) => otro.id);
                        [ids[indice], ids[indice + salto]] = [ids[indice + salto], ids[indice]];
                        datos.enviar("ordenar_apartados", {ids}).catch((error) => alert(error.message)).then(recargar)
                            .then(() => caja.querySelector(`[data-apartado="${apartado.id}"] button:not(:disabled)`)?.focus());
                    });
                    boton.disabled = !apartados[indice + salto];
                    return boton;
                });
                const fila = this.crearFila(apartado, comisiones, null,
                    [...mover, ...this.botonesEditar(apartado, () => formulario(apartado), recargar)]);
                fila.dataset.apartado = apartado.id;
                lista.appendChild(fila);
            });
            caja.replaceChildren(
                piezas.crear("p", "", idioma.texto("reuniones.apartados_base_ayuda")), lista,
                piezas.boton(idioma.texto("reuniones.nuevo_apartado"), "boton-crear", () => formulario(null))
            );
        }).catch((error) => caja.replaceChildren(piezas.crear("p", "", error.message)));
    }
}
