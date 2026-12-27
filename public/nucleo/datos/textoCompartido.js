// E-65: un texto que pueden escribir varias personas (acta o conclusión de un punto), con guardado
// automático. No tiene HTML: vive en la capa de datos, así que lo escrito no se pierde aunque la
// pantalla se vuelva a pintar o se abra otro punto antes de guardar.
//
// Cada guardado dice sobre qué revisión se escribió. Si otra persona ha guardado antes, el servidor
// no lo acepta y devuelve lo suyo: queda en «conflicto» hasta que se elija con qué texto seguir.
class IngeriarTextoCompartido {
    static ESPERA = 1000;
    static REINTENTO = 5000;

    // enviar(texto, revision): promesa con {revision}.
    constructor({texto, revision, enviar}) {
        this.enviar = enviar;
        this.texto = texto;
        this.guardado = texto;
        this.revision = revision;
        this.conflicto = null;
        this.error = "";
        this.enviando = null;
        this.temporizador = null;
        // Lo pone el editor que lo está enseñando.
        this.alCambiar = () => {};
    }

    pendiente() {
        return this.texto.trim() !== this.guardado.trim();
    }

    escribir(texto) {
        this.texto = texto;
        this.programar(IngeriarTextoCompartido.ESPERA);
        this.alCambiar();
    }

    programar(espera) {
        clearTimeout(this.temporizador);
        this.temporizador = setTimeout(() => this.guardar(), espera);
    }

    guardar() {
        clearTimeout(this.temporizador);
        // De uno en uno: al terminar se mira si se ha seguido escribiendo.
        if (this.enviando) {
            return this.enviando;
        }
        if (this.conflicto || !this.pendiente()) {
            return Promise.resolve();
        }
        const enviado = this.texto;
        this.enviando = this.enviar(enviado, this.revision).then(({revision}) => {
            this.guardado = enviado;
            this.revision = revision;
            this.error = "";
            if (this.pendiente()) {
                this.programar(IngeriarTextoCompartido.ESPERA);
            }
        }).catch((error) => {
            if (error.actual) {
                this.conflicto = error.actual;
                return;
            }
            this.error = error.message;
            // Sin conexión o con el servidor caído se vuelve a intentar; un rechazo no va a cambiar.
            if (!error.estado || error.estado >= 500) {
                this.programar(IngeriarTextoCompartido.REINTENTO);
            }
        }).finally(() => {
            this.enviando = null;
            this.alCambiar();
        });
        this.alCambiar();
        return this.enviando;
    }

    // Lo que hay en el servidor. Solo se pone si no hay nada propio sin guardar; si lo hay, el
    // siguiente guardado dará el conflicto.
    sincronizar(texto, revision) {
        if (revision <= this.revision || this.enviando) {
            return;
        }
        if (this.conflicto) {
            this.conflicto = {texto, revision};
        } else if (!this.pendiente()) {
            this.texto = texto;
            this.guardado = texto;
            this.revision = revision;
        }
        this.alCambiar();
    }

    // Se sigue con el texto elegido, que ya cuenta con el de la otra persona.
    resolver(texto) {
        this.guardado = this.conflicto.texto;
        this.revision = this.conflicto.revision;
        this.conflicto = null;
        this.texto = texto;
        const guardado = this.guardar();
        this.alCambiar();
        return guardado;
    }
}
