// E-41: campos para elegir dónde van unas fotos de la galería, al subirlas o al moverlas. Lo
// usan la galería de escritorio (en su ventana) y la del móvil (en su pantalla).
//   1. Ronda: las que ofrece el servidor y «Otra ronda anterior…», con el año en que empezó.
//   2. Destino: los tipos de evento y, al final, «Drive».
//   3. Con un tipo: el evento de esa ronda y ese tipo, o «Sin evento concreto».
//      Con Drive: la carpeta (o la raíz del Drive).
// El servidor vuelve a comprobarlo todo (api/galeria.php, leerDestino).
class IngeriarDestinoGaleria {
    constructor({datosGaleria, listado, prefijo, inicial = {}, alCambiar = () => {}}) {
        this.datosGaleria = datosGaleria;
        // Lo que ya se ha listado (para las carpetas del Drive de cada ronda).
        this.listado = listado;
        this.prefijo = prefijo;
        this.inicial = inicial;
        this.alCambiar = alCambiar;
        this.eventosPorRonda = new Map();
    }

    // Pinta los campos en el contenedor. Devuelve una promesa que se cumple al cargar las opciones.
    pintar(contenedor) {
        return this.datosGaleria.opciones().then((opciones) => {
            this.opciones = opciones;
            this.ronda = this.crearSelector("ronda", idioma.texto("galeria.campo_ronda"));
            opciones.rondas.forEach((ronda) => this.ronda.select.appendChild(this.opcion(ronda.ano, ronda.nombre)));
            this.ronda.select.appendChild(this.opcion("otra", idioma.texto("galeria.otra_ronda")));

            // «Otra ronda anterior…»: el año en que empezó (1998 = ronda 1998-1999).
            this.otra = this.crearCampo("otra", idioma.texto("galeria.campo_ano_ronda"), "input");
            this.otra.control.type = "number";
            this.otra.control.min = String(opciones.primera_ronda);
            // Anterior a la más antigua de la lista (las demás ya están en ella).
            this.otra.control.max = String((opciones.rondas.at(-1)?.ano ?? new Date().getFullYear()) - 1);
            this.otra.control.step = "1";

            this.destino = this.crearSelector("destino", idioma.texto("galeria.campo_destino"));
            opciones.tipos.forEach((tipo) => this.destino.select.appendChild(this.opcion(tipo.codigo, tipo.nombre)));
            this.destino.select.appendChild(this.opcion("drive", idioma.texto("galeria.drive")));

            this.evento = this.crearSelector("evento", idioma.texto("galeria.evento"));
            this.carpeta = this.crearSelector("carpeta", idioma.texto("galeria.campo_carpeta"));

            contenedor.append(this.ronda.campo, this.otra.campo, this.destino.campo, this.evento.campo, this.carpeta.campo);
            this.aplicarInicial();
            this.ronda.select.addEventListener("change", () => this.actualizar());
            this.otra.control.addEventListener("change", () => this.actualizar());
            this.destino.select.addEventListener("change", () => this.actualizar());
            this.evento.select.addEventListener("change", () => this.alCambiar(this.valor()));
            this.carpeta.select.addEventListener("change", () => this.alCambiar(this.valor()));
            return this.actualizar();
        });
    }

    crearCampo(nombre, texto, etiquetaControl) {
        const campo = document.createElement("div");
        campo.className = "campo";
        const etiqueta = document.createElement("label");
        etiqueta.textContent = texto;
        const control = document.createElement(etiquetaControl);
        control.id = this.prefijo + "-" + nombre;
        control.name = nombre;
        etiqueta.htmlFor = control.id;
        campo.append(etiqueta, control);
        return {campo, control};
    }

    crearSelector(nombre, texto) {
        const {campo, control} = this.crearCampo(nombre, texto, "select");
        control.required = true;
        return {campo, select: control};
    }

    opcion(valor, texto) {
        const opcion = document.createElement("option");
        opcion.value = String(valor);
        opcion.textContent = texto;
        return opcion;
    }

    // Lo elegido al abrir: lo que se está viendo en la galería, o la ronda más reciente.
    aplicarInicial() {
        const {ronda, tipo, evento, carpeta} = this.inicial;
        if (ronda) {
            if (this.opciones.rondas.some((opcion) => opcion.ano === ronda)) {
                this.ronda.select.value = String(ronda);
            } else {
                this.ronda.select.value = "otra";
                this.otra.control.value = String(ronda);
            }
        }
        if (tipo) {
            this.destino.select.value = tipo;
        }
        this.eventoInicial = evento ?? null;
        this.carpetaInicial = carpeta ?? null;
    }

    anoElegido() {
        if (this.ronda.select.value !== "otra") {
            return Number(this.ronda.select.value);
        }
        const ano = Number(this.otra.control.value);
        return Number.isInteger(ano) && ano >= this.opciones.primera_ronda ? ano : null;
    }

    esDrive() {
        return this.destino.select.value === "drive";
    }

    // Rehace las opciones de evento o de carpeta según la ronda y el destino.
    actualizar() {
        const otra = this.ronda.select.value === "otra";
        this.otra.campo.hidden = !otra;
        this.otra.control.required = otra;
        const ano = this.anoElegido();
        this.evento.campo.hidden = this.esDrive();
        this.carpeta.campo.hidden = !this.esDrive();
        this.evento.select.required = !this.esDrive();
        this.carpeta.select.required = this.esDrive();

        if (this.esDrive()) {
            const ronda = IngeriarDatosGaleria.buscarRonda(this.listado, ano);
            // «0» y no "": un select obligatorio no da por buena la opción vacía.
            const opciones = [this.opcion("0", idioma.texto("galeria.raiz_drive"))];
            IngeriarDatosGaleria.carpetasEnLista(ronda).forEach((carpeta) => {
                opciones.push(this.opcion(carpeta.id, "\u00a0\u00a0".repeat(carpeta.nivel) + carpeta.nombre));
            });
            this.carpeta.select.replaceChildren(...opciones);
            if (this.carpetaInicial !== null) {
                this.carpeta.select.value = String(this.carpetaInicial);
                this.carpetaInicial = null;
            }
            this.alCambiar(this.valor());
            return Promise.resolve();
        }
        const tipo = this.destino.select.value;
        const pedido = ano === null ? Promise.resolve([]) : this.eventosDe(ano);
        return pedido.then((eventos) => {
            const opciones = [this.opcion("0", idioma.texto("galeria.sin_evento"))];
            eventos.filter((evento) => evento.tipo === tipo).forEach((evento) => {
                opciones.push(this.opcion(evento.id, idioma.fecha(String(evento.fecha_inicio).substring(0, 10),
                    {day: "2-digit", month: "2-digit", year: "numeric"}) + " · " + evento.nombre));
            });
            this.evento.select.replaceChildren(...opciones);
            if (this.eventoInicial !== null) {
                this.evento.select.value = String(this.eventoInicial);
                this.eventoInicial = null;
            }
            this.alCambiar(this.valor());
        });
    }

    eventosDe(ano) {
        if (!this.eventosPorRonda.has(ano)) {
            this.eventosPorRonda.set(ano, this.datosGaleria.eventos(ano));
        }
        return this.eventosPorRonda.get(ano);
    }

    // {ronda, destino, tipo, evento, carpeta}, como lo espera api/galeria.php.
    valor() {
        const drive = this.esDrive();
        return {
            ronda: this.anoElegido(),
            destino: drive ? "drive" : "tipo",
            tipo: drive ? "" : this.destino.select.value,
            evento: drive ? "" : this.evento.select.value,
            carpeta: drive ? this.carpeta.select.value : ""
        };
    }
}
