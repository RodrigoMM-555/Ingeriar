// E-63: Reuniones en la interfaz móvil: la lista de puntos y, al tocar uno, su pantalla. Usa las
// piezas y los formularios del escritorio (nucleo/reuniones.js) en una instancia propia que, al
// guardar, pone al día la pantalla móvil.
class IngeriarMovilReuniones {
    constructor({movil, utilidades, datos}) {
        this.movil = movil;
        this.datos = datos;
        // Cómo se pone al día la pantalla que se ve, sin volver a pintarla entera (E-65).
        this.refrescar = null;
        this.piezas = new IngeriarReuniones({utilidades, datos, alCambiar: () => this.alCambiar()});
        this.piezas.abrirReunion = (id) => this.abrir(id);
        // Tras borrar el punto que se está viendo, a la lista (que se vuelve a cargar).
        this.piezas.alBorrarPunto = () => window.history.back();
    }

    alCambiar() {
        const {refrescar} = this;
        if (!refrescar?.viva()) {
            this.movil.repintar();
            return Promise.resolve();
        }
        return this.datos.cargarReunion().then(() => refrescar.viva() && refrescar.pintar())
            .catch(() => this.movil.repintar());
    }

    abrir(idReunion) {
        this.datos.idReunion = idReunion;
        this.movil.abrir({titulo: idioma.texto("menu.reunion"), pintar: (zona) => this.pintarReunion(zona)});
    }

    pintarReunion(zona) {
        this.conDatos(zona, () => this.piezas.pintarPasando(zona, () => {
            const lista = this.movil.crear("div", "columnas-reunion lista-reunion-movil");
            lista.append(...this.piezas.crearListas((id) => this.abrirPunto(id)));
            zona.replaceChildren(this.piezas.crearCabecera(), lista);
        }));
    }

    // E-67: «puntos» o «actas».
    pintarArchivo(zona, pantalla) {
        this.piezas.actas.pintar(zona, pantalla).catch((error) => this.movil.mensaje(zona, error.message, "aviso-error"));
    }

    abrirPunto(id) {
        this.movil.abrir({
            titulo: idioma.texto("reuniones.punto"),
            pintar: (zona) => this.conDatos(zona, () => {
                const punto = this.datos.punto(id);
                const ficha = zona.querySelector(":scope > .ficha-punto");
                if (punto && ficha) {
                    this.piezas.actualizarDetalle(ficha, punto);
                } else if (punto) {
                    zona.replaceChildren(this.piezas.crearDetalle(punto));
                } else {
                    zona.replaceChildren();
                    this.movil.mensaje(zona, idioma.texto("errores.reuniones.punto_no_existe"));
                }
            })
        });
    }

    // pintar: dibuja la pantalla o, si ya lo está, la pone al día. Se repite con cada cambio.
    conDatos(zona, pintar) {
        const pantalla = this.movil.actual;
        this.refrescar = null;
        this.movil.esqueleto(zona);
        this.datos.cargarReunion().then(() => {
            // Si mientras cargaba se ha cambiado de pantalla, no se pinta encima.
            if (this.movil.actual !== pantalla) {
                return;
            }
            const viva = () => this.movil.actual === pantalla && this.refrescar?.pintar === completo;
            const completo = () => {
                pintar();
                this.datos.vigilar(viva, completo);
            };
            this.refrescar = {viva, pintar: completo};
            zona.replaceChildren();
            completo();
        }).catch((error) => {
            if (this.movil.actual === pantalla) {
                zona.replaceChildren();
                this.movil.mensaje(zona, error.message, "aviso-error");
            }
        });
    }
}
