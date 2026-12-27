// E-63: Reuniones en la interfaz móvil: la lista de puntos y, al tocar uno, su pantalla. Usa las
// piezas y los formularios del escritorio (nucleo/reuniones.js) en una instancia propia que, al
// guardar, repinta la pantalla móvil.
class IngeriarMovilReuniones {
    constructor({movil, utilidades, datos}) {
        this.movil = movil;
        this.datos = datos;
        this.piezas = new IngeriarReuniones({utilidades, datos, alCambiar: () => movil.repintar()});
        // Tras borrar el punto que se está viendo, a la lista (que se vuelve a cargar).
        this.piezas.alBorrarPunto = () => window.history.back();
    }

    abrir(idReunion) {
        this.datos.idReunion = idReunion;
        this.movil.abrir({titulo: idioma.texto("menu.reunion"), pintar: (zona) => this.pintarReunion(zona)});
    }

    pintarReunion(zona) {
        this.conDatos(zona, () => zona.append(
            this.piezas.crearCabecera(),
            ...this.piezas.crearListas((id) => this.abrirPunto(id))
        ));
    }

    abrirPunto(id) {
        this.movil.abrir({
            titulo: idioma.texto("reuniones.punto"),
            pintar: (zona) => this.conDatos(zona, () => {
                const punto = this.datos.punto(id);
                if (punto) {
                    zona.appendChild(this.piezas.crearDetalle(punto));
                } else {
                    this.movil.mensaje(zona, idioma.texto("errores.reuniones.punto_no_existe"));
                }
            })
        });
    }

    conDatos(zona, pintar) {
        const pantalla = this.movil.actual;
        this.movil.esqueleto(zona);
        this.datos.cargarReunion().then(() => {
            // Si mientras cargaba se ha cambiado de pantalla, no se pinta encima.
            if (this.movil.actual !== pantalla) {
                return;
            }
            zona.replaceChildren();
            pintar();
        }).catch((error) => {
            if (this.movil.actual === pantalla) {
                zona.replaceChildren();
                this.movil.mensaje(zona, error.message, "aviso-error");
            }
        });
    }
}
