// E-65 y E-72: un texto que pueden escribir varias personas (acta o conclusión de un punto), con
// guardado automático. No tiene HTML: vive en la capa de datos, así que lo escrito no se pierde
// aunque la pantalla se vuelva a pintar o se abra otro punto antes de guardar.
//
// En directo (E-72): cada cambio se manda al momento como una operación y los de los demás se
// aplican según llegan (operacionesTexto.js). Solo hay un cambio enviado sin confirmar; lo que se
// escriba mientras tanto se junta y va después. Guarda el servidor.
//
// Sin directo (E-65): se guarda entero al dejar de escribir, diciendo sobre qué revisión. Si otra
// persona ha guardado antes, el servidor no lo acepta y devuelve lo suyo: queda en «conflicto»
// hasta que se elija con qué texto seguir, o hasta que vuelva el directo, que los une.
class IngeriarTextoCompartido {
    static ESPERA = 1000;
    static REINTENTO = 5000;
    // Si se corta el directo, lo que se espera a que vuelva antes de guardar por el otro camino.
    static ESPERA_CORTE = 6000;
    // Sin confirmación en este tiempo, la conexión está rota aunque no lo parezca.
    static ESPERA_CONFIRMACION = 10000;
    // Una composición del teclado (una palabra a medias en el móvil) retiene los cambios ajenos.
    static ESPERA_COMPOSICION = 2500;
    // E-71: lo que se deja sin confirmar antes de guardarlo en el dispositivo.
    static ESPERA_BORRADOR = 300;

    // enviar(texto, revision): guarda sin directo; promesa con {revision}.
    // transmitir(mensaje): manda un mensaje en directo; false si no se puede.
    // apuntar(borrador): guarda en el dispositivo lo que falta por enviar; con null, lo quita (E-71).
    constructor({texto, revision, enviar, transmitir, alCortar, apuntar = () => {}}) {
        this.apuntar = apuntar;
        this.enviar = enviar;
        this.transmitir = transmitir;
        this.alCortar = alCortar;
        this.texto = texto;
        this.guardado = texto;
        this.revision = revision;
        this.conflicto = null;
        this.error = "";
        this.enviando = null;
        this.temporizador = null;
        // En directo: el texto del servidor (null si no se ha entrado), su número de cambio, el
        // cambio enviado sin confirmar {op, n} y lo escrito después.
        // «vida» cambia si el servidor ha tenido que volver a abrir el texto.
        this.base = null;
        this.rev = 0;
        this.vida = null;
        this.enDirecto = false;
        this.abriendo = false;
        this.enviado = null;
        this.cola = null;
        this.numero = 0;
        this.todoGuardado = true;
        // Los demás en este texto: identificador → {nombre, cursor, hora}.
        this.otros = new Map();
        this.retenidos = null;
        // De un borrador recuperado: el texto con lo que se envió sin que llegara la confirmación.
        this.dudoso = null;
        // Lo pone el editor que lo está enseñando.
        this.alCambiar = () => {};
    }

    // ---------- En el dispositivo (E-71) ----------

    // Lo que hace falta para seguir donde se estaba, o null si no falta nada por enviar.
    borrador() {
        if (!this.pendiente()) {
            return null;
        }
        const base = this.base ?? this.guardado;
        return {texto: this.texto, guardado: base, revision: this.revision,
            enviado: this.enviado ? IngeriarOperacionesTexto.aplicar(base, this.enviado.op) : this.dudoso};
    }

    apuntarPronto() {
        this.esperaBorrador ??= setTimeout(() => this.apuntarYa(), IngeriarTextoCompartido.ESPERA_BORRADOR);
    }

    apuntarYa() {
        clearTimeout(this.esperaBorrador);
        this.esperaBorrador = null;
        this.apuntar(this.borrador());
    }

    // Pone un borrador de otra vez. Se une a lo que haya ahora como tras un corte.
    recuperar({texto, guardado, revision, enviado}) {
        this.texto = texto;
        this.guardado = guardado;
        this.revision = revision;
        this.dudoso = enviado;
        this.programar(IngeriarTextoCompartido.ESPERA_CORTE);
    }

    // Si hay algo que todavía no ha salido de este navegador.
    pendiente() {
        return this.enDirecto ? Boolean(this.enviado) : this.texto.trim() !== this.guardado.trim();
    }

    // Lo que se enseña debajo del cuadro.
    estado() {
        if (this.enDirecto) {
            return this.enviado || !this.todoGuardado ? "guardando" : "guardado";
        }
        return this.enviando ? "guardando" : (this.pendiente() ? "sin_guardar" : "guardado");
    }

    // cursor: [inicio, fin] de la selección, ya con el texto nuevo.
    escribir(texto, cursor = [texto.length, texto.length]) {
        const operacion = IngeriarOperacionesTexto.diferencia(this.texto, texto, cursor[1]);
        this.texto = texto;
        if (this.enDirecto) {
            this.cambiar(operacion, cursor);
        } else {
            // Durante un corte se apunta igual, para seguir después sin perder el hilo.
            if (this.base !== null) {
                this.juntar(operacion);
            }
            this.programar(IngeriarTextoCompartido.ESPERA);
        }
        this.apuntarPronto();
        this.alCambiar();
    }

    // ---------- En directo ----------

    cambiar(operacion, cursor) {
        if (!operacion.some((parte) => typeof parte === "string" || parte < 0)) {
            return;
        }
        this.cursor = cursor;
        this.todoGuardado = false;
        if (this.enviado) {
            this.juntar(operacion);
        } else {
            this.mandar(operacion);
        }
    }

    juntar(operacion) {
        this.cola = this.cola ? IngeriarOperacionesTexto.componer(this.cola, operacion) : operacion;
    }

    // Lo escrito aquí que el servidor no tiene, como una sola operación sobre «base».
    propio() {
        const partes = [this.enviado?.op, this.cola].filter(Boolean);
        return partes.length ? partes.reduce(IngeriarOperacionesTexto.componer) : null;
    }

    // Pide el texto. Si se tenía de antes, dice hasta dónde, para recibir solo lo que falta.
    abrir() {
        if (!this.enDirecto && !this.abriendo) {
            this.abriendo = this.transmitir({t: "abrir", rev: this.rev, vida: this.base === null ? null : this.vida});
        }
    }

    mandar(op) {
        this.enviado = {op, n: ++this.numero};
        this.transmitir({t: "op", op, n: this.numero, rev: this.rev, cursor: this.cursor});
        clearTimeout(this.temporizador);
        this.temporizador = setTimeout(() => this.alCortar(), IngeriarTextoCompartido.ESPERA_CONFIRMACION);
    }

    // El cursor propio, para que lo vean los demás. Con cambios sin confirmar ya va con ellos.
    moverCursor(cursor) {
        if (this.enDirecto && !this.enviado) {
            this.transmitir({t: "cursor", cursor, rev: this.rev});
        }
    }

    recibir(mensaje) {
        // Con una palabra a medias en el teclado del móvil, cambiar el cuadro la estropearía.
        if (this.retenidos && mensaje.t !== "texto" && (mensaje.t === "op" || this.retenidos.length)) {
            this.retenidos.push(mensaje);
            return;
        }
        this["al_" + mensaje.t]?.(mensaje);
        this.apuntarPronto();
        this.alCambiar();
    }

    retener() {
        this.retenidos ??= [];
        clearTimeout(this.esperaComposicion);
        this.esperaComposicion = setTimeout(() => this.soltarRetenidos(), IngeriarTextoCompartido.ESPERA_COMPOSICION);
    }

    soltarRetenidos() {
        const retenidos = this.retenidos || [];
        clearTimeout(this.esperaComposicion);
        this.retenidos = null;
        retenidos.forEach((mensaje) => this.recibir(mensaje));
    }

    // El texto entero: al abrirlo, al volver de un corte o si el servidor no ha podido seguir el hilo.
    // pasados: tras un corte, los cambios que ha habido, [[operación, si es de aquí], …]. Así se sigue
    // justo donde se estaba. Sin ellos se compara lo que hay con lo que había.
    al_texto({texto, rev, revision, cursores, guardado, lleno, vida, pasados}) {
        const {aplicar, comparar, transformar} = IngeriarOperacionesTexto;
        clearTimeout(this.temporizador);
        this.retenidos &&= [];
        if (pasados && this.base !== null && !lleno) {
            pasados.forEach(([op, mio]) => {
                if (mio && this.enviado) {
                    this.enviado = null;
                } else {
                    [this.enviado && [this.enviado, "op"], this.cola && [this, "cola"]].filter(Boolean).forEach(([donde, campo]) => {
                        [donde[campo], op] = transformar(donde[campo], op);
                    });
                }
            });
        } else {
            // Si lo que se envió sin confirmar ya está en el servidor, se cuenta desde ahí: no se repite.
            if (this.dudoso !== null && IngeriarTextoCompartido.contiene(texto, this.guardado, this.dudoso)) {
                this.guardado = this.dudoso;
            }
            const comun = this.base ?? this.guardado;
            let propio = this.base === null ? comparar(comun, this.texto) : this.propio();
            const ajeno = comparar(comun, texto);
            // Si no cabe, no se vuelve a mandar. Si lo propio ya estaba (se guardó antes del corte), tampoco.
            const nada = lleno || !propio || comun === this.texto || this.texto === texto
                || JSON.stringify(propio) === JSON.stringify(ajeno);
            if (!nada) {
                [propio] = transformar(propio, ajeno);
            }
            this.enviado = null;
            this.cola = nada ? null : propio;
        }
        this.dudoso = null;
        this.base = texto;
        this.guardado = texto;
        this.rev = rev;
        this.vida = vida;
        this.revision = revision;
        this.enDirecto = true;
        this.abriendo = false;
        this.conflicto = null;
        this.error = lleno ? idioma.texto("errores.reuniones.texto_acta") : "";
        this.otros = new Map(cursores.map((otro) => [otro.de, {nombre: otro.nombre, cursor: otro.cursor, hora: 0}]));
        this.cursor = null;
        const mio = this.propio();
        this.texto = mio ? aplicar(texto, mio) : texto;
        this.todoGuardado = guardado && !mio;
        this.enviado = null;
        this.cola = null;
        if (mio) {
            this.cambiar(mio, null);
        }
    }

    // Si en «texto» está todo lo que «despues» añade a «antes».
    static contiene(texto, antes, despues) {
        const nuevo = IngeriarOperacionesTexto.comparar(antes, despues).filter((parte) => typeof parte === "string" && parte.trim());
        return nuevo.length > 0 && nuevo.every((parte) => texto.includes(parte) && !antes.includes(parte));
    }

    al_ok({rev, n}) {
        if (this.enviado?.n !== n) {
            return;
        }
        clearTimeout(this.temporizador);
        this.base = IngeriarOperacionesTexto.aplicar(this.base, this.enviado.op);
        this.rev = rev;
        this.enviado = null;
        if (this.cola) {
            const {cola} = this;
            this.cola = null;
            this.mandar(cola);
        }
    }

    al_op({op, rev, de, nombre, cursor}) {
        const {aplicar, transformar, mover} = IngeriarOperacionesTexto;
        this.base = aplicar(this.base, op);
        this.rev = rev;
        this.todoGuardado = false;
        // Lo que falta por confirmar se adapta a lo que llega, y al revés.
        [this.enviado && [this.enviado, "op"], this.cola && [this, "cola"]].filter(Boolean).forEach(([donde, campo]) => {
            [donde[campo], op] = transformar(donde[campo], op);
        });
        this.texto = aplicar(this.texto, op);
        this.cursor = this.cursor?.map((posicion) => mover(posicion, op));
        this.otros.forEach((otro) => {
            otro.cursor = otro.cursor?.map((posicion) => mover(posicion, op));
        });
        if (de) {
            // Su cursor viene en el texto del servidor: se pasa al de esta pantalla.
            const aqui = (posicion) => [this.enviado?.op, this.cola].filter(Boolean).reduce(mover, posicion);
            this.otros.set(de, {nombre, cursor: cursor?.map(aqui), hora: Date.now(), movido: Date.now()});
            this.repasar();
        }
    }

    al_cursor({de, nombre, cursor}) {
        if (cursor) {
            const {mover} = IngeriarOperacionesTexto;
            this.otros.set(de, {...this.otros.get(de), nombre, movido: Date.now(),
                cursor: cursor.map((posicion) => [this.enviado?.op, this.cola].filter(Boolean).reduce(mover, posicion))});
            this.repasar();
        } else {
            this.otros.delete(de);
        }
    }

    al_guardado({rev, revision}) {
        this.revision = revision;
        this.error = "";
        if (rev >= this.rev && !this.enviado) {
            this.todoGuardado = true;
        }
    }

    al_sin_guardar() {
        this.error = idioma.texto("reuniones.no_se_guarda");
    }

    // Ya no se puede escribir aquí: lo que no haya llegado se queda a la vista.
    al_negado() {
        this.cortar();
        clearTimeout(this.temporizador);
        this.error = idioma.texto("errores.reuniones.no_escribe_acta");
    }

    al_sin_texto() {
        this.cortar();
    }

    // Para quitar «está escribiendo» y los nombres de los cursores cuando paran.
    repasar() {
        clearTimeout(this.espera);
        this.espera = setTimeout(() => this.alCambiar(), 3100);
    }

    // Quiénes han escrito hace un momento.
    escribiendo() {
        return [...this.otros.values()].filter((otro) => Date.now() - otro.hora < 3000).map((otro) => otro.nombre);
    }

    // Se sigue sin directo. «base» y «enviado» se quedan para unirlo todo al volver.
    cortar() {
        this.abriendo = false;
        this.otros.clear();
        if (this.retenidos?.length) {
            this.soltarRetenidos();
        }
        if (!this.enDirecto) {
            return;
        }
        this.enDirecto = false;
        this.guardado = this.base;
        clearTimeout(this.temporizador);
        if (this.pendiente()) {
            this.programar(IngeriarTextoCompartido.ESPERA_CORTE);
        }
        this.alCambiar();
    }

    // ---------- Sin directo ----------

    programar(espera) {
        clearTimeout(this.temporizador);
        this.temporizador = setTimeout(() => this.guardar(), espera);
    }

    guardar() {
        // En directo guarda el servidor: aquí solo hay que esperar a que lo tenga todo.
        if (this.enDirecto) {
            const limite = Date.now() + 5000;
            const esperar = () => (this.enDirecto && this.enviado && Date.now() < limite
                ? new Promise((resolver) => setTimeout(resolver, 50)).then(esperar)
                : Promise.resolve());
            return esperar();
        }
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
            // Si mientras tanto ha vuelto el directo, ya lo ha unido él.
            if (this.enDirecto) {
                return;
            }
            this.base = null;
            this.enviado = null;
            this.cola = null;
            this.guardado = enviado;
            this.revision = revision;
            this.dudoso = null;
            this.error = "";
            if (this.pendiente()) {
                this.programar(IngeriarTextoCompartido.ESPERA);
            }
        }).catch((error) => {
            if (this.enDirecto) {
                return;
            }
            // Lo que hay es lo que se mandó antes, cuya respuesta no llegó: se sigue desde ahí.
            if (error.actual && this.dudoso !== null && error.actual.texto === this.dudoso.trim()) {
                this.guardado = error.actual.texto;
                this.revision = error.actual.revision;
                this.dudoso = null;
                this.programar(0);
                return;
            }
            if (error.actual) {
                this.conflicto = error.actual;
                return;
            }
            if (error.sinConexion) {
                this.dudoso = enviado;
            }
            this.error = error.sinConexion ? idioma.texto("reuniones.guardado_aqui") : error.message;
            // Sin conexión o con el servidor caído se vuelve a intentar; un rechazo no va a cambiar.
            if (!error.estado || error.estado >= 500) {
                this.programar(IngeriarTextoCompartido.REINTENTO);
            }
        }).finally(() => {
            this.enviando = null;
            this.apuntarYa();
            this.alCambiar();
        });
        this.alCambiar();
        return this.enviando;
    }

    // Lo que hay en el servidor. Solo se pone si no hay nada propio sin guardar; si lo hay, el
    // siguiente guardado dará el conflicto.
    sincronizar(texto, revision) {
        if (this.enDirecto || revision <= this.revision || this.enviando) {
            return;
        }
        if (this.conflicto) {
            this.conflicto = {texto, revision};
        } else if (!this.pendiente()) {
            this.texto = texto;
            this.guardado = texto;
            this.revision = revision;
            this.base = null;
            this.enviado = null;
            this.cola = null;
        }
        this.apuntarPronto();
        this.alCambiar();
    }

    // Se sigue con el texto elegido, que ya cuenta con el de la otra persona.
    resolver(texto) {
        this.guardado = this.conflicto.texto;
        this.revision = this.conflicto.revision;
        this.base = null;
        this.enviado = null;
        this.cola = null;
        this.conflicto = null;
        this.texto = texto;
        this.dudoso = null;
        this.apuntarYa();
        const guardado = this.guardar();
        this.alCambiar();
        return guardado;
    }
}
