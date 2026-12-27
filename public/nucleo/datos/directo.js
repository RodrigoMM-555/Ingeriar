// E-72: conexión con el servidor de reuniones en directo (server/directo/servidor.py). Solo lleva y
// trae mensajes; qué hacer con ellos lo sabe la capa de datos de las reuniones. Si no hay directo o
// se corta, avisa y sigue intentándolo, cada vez con más espera.
class IngeriarDirecto {
    static ESPERA_MAXIMA = 60000;
    // El servidor corta a los 10 minutos con el mismo pase.
    static RENOVAR = 8 * 60000;

    // alRecibir(mensaje); alCambiarEstado(conectado).
    constructor({utilidades, alRecibir, alCambiarEstado}) {
        this.utilidades = utilidades;
        this.alRecibir = alRecibir;
        this.alCambiarEstado = alCambiarEstado;
        // Identifica a esta pestaña aunque se corte la conexión y vuelva.
        this.cliente = Math.random().toString(36).slice(2) + Date.now().toString(36);
        this.id = null;
        this.socket = null;
        this.conectado = false;
        this.fallos = 0;
        this.temporizador = null;
        this.renovacion = null;
        // Al volver la red no se espera al siguiente intento.
        window.addEventListener("online", () => this.id && !this.socket && this.abrir());
    }

    conectar(id) {
        if (this.id === id) {
            return;
        }
        this.cerrar();
        this.id = id;
        this.fallos = 0;
        this.abrir();
    }

    cerrar() {
        this.id = null;
        clearTimeout(this.temporizador);
        this.soltar();
    }

    // Deja el socket actual sin esperar a que se cierre.
    soltar() {
        const {socket, conectado} = this;
        clearInterval(this.renovacion);
        this.socket = null;
        this.conectado = false;
        socket?.close();
        if (conectado) {
            this.alCambiarEstado(false);
        }
    }

    pedirPase() {
        return this.utilidades.obtenerJson("api/reuniones.php?accion=directo&id=" + this.id);
    }

    abrir() {
        const {id} = this;
        clearTimeout(this.temporizador);
        this.pedirPase().then(({activo, url, pase}) => {
            if (this.id !== id || this.socket) {
                return;
            }
            if (!activo) {
                // No está instalado en este servidor, o la reunión ya ha terminado.
                this.reintentar(IngeriarDirecto.ESPERA_MAXIMA);
                return;
            }
            const socket = new WebSocket(url || location.origin.replace(/^http/, "ws") + "/directo");
            this.socket = socket;
            socket.onopen = () => socket.send(JSON.stringify({t: "hola", pase, cliente: this.cliente}));
            socket.onmessage = (evento) => {
                if (this.socket !== socket) {
                    return;
                }
                const mensaje = JSON.parse(evento.data);
                if (mensaje.t === "dentro") {
                    this.conectado = true;
                    this.fallos = 0;
                    clearInterval(this.renovacion);
                    this.renovacion = setInterval(() => this.renovar(), IngeriarDirecto.RENOVAR);
                    this.alCambiarEstado(true);
                }
                this.alRecibir(mensaje);
            };
            socket.onclose = () => {
                if (this.socket === socket) {
                    this.soltar();
                    this.reintentar();
                }
            };
        }).catch(() => this.id === id && this.reintentar());
    }

    reintentar(espera = Math.min(IngeriarDirecto.ESPERA_MAXIMA, 1000 * 2 ** this.fallos)) {
        this.fallos++;
        clearTimeout(this.temporizador);
        // Con un poco de azar, para que al volver el servidor no entren todos a la vez.
        this.temporizador = setTimeout(() => this.id && !this.socket && this.abrir(), espera * (0.75 + Math.random() / 2));
    }

    renovar() {
        this.pedirPase().then(({pase}) => pase && this.enviar({t: "pase", pase})).catch(() => {});
    }

    // Corta y vuelve a entrar: el servidor ha dejado de contestar.
    reiniciar() {
        if (this.socket) {
            this.soltar();
            this.reintentar();
        }
    }

    enviar(mensaje) {
        if (!this.conectado || this.socket.readyState !== WebSocket.OPEN) {
            return false;
        }
        this.socket.send(JSON.stringify(mensaje));
        return true;
    }
}
