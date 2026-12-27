// Borrado definitivo de un educando dado de baja (E-86), para quien gestiona la conservación de
// datos. Sale del formulario de edición y usa su ventana: dice qué se pierde, ofrece borrar las
// cuentas que se quedan sin educandos y pide escribir el nombre. El servidor lo vuelve a comprobar.
class IngeriarBorradoEducando {
    static RUTA = "api/superapi.php?ruta=eliminar_educando";

    constructor({utilidades, formulario}) {
        this.utilidades = utilidades;
        this.formulario = formulario;
    }

    puede(educando) {
        return Boolean(educando.fecha_baja) && this.utilidades.tienePermiso("conservacion.gestionar");
    }

    abrir(educando) {
        return this.utilidades.obtenerJson(IngeriarBorradoEducando.RUTA + "&id=" + encodeURIComponent(educando.id))
            .then((datos) => this.pintar(educando.id, datos))
            .catch((error) => alert(error.message));
    }

    pintar(id, datos) {
        const paso = document.createElement("form");
        paso.className = "formulario vista-superficie vista-formulario borrar-educando";
        paso.appendChild(this.parrafo(idioma.texto("borrar_educando.aviso", {nombre: datos.nombre})));

        const lista = document.createElement("ul");
        lista.appendChild(this.elemento("li", idioma.texto("borrar_educando.datos")));
        ["fichas", "asistencias", "circulares", "ausencias"].filter((clave) => datos.contenido[clave]).forEach((clave) =>
            lista.appendChild(this.elemento("li", idioma.texto("borrar_educando." + clave, {n: datos.contenido[clave]}))));
        paso.appendChild(lista);

        // Con actividad casi seguro que es alguien que ha estado en el grupo, no un alta equivocada.
        if (datos.contenido.asistencias || datos.contenido.ausencias) {
            const aviso = this.parrafo(idioma.texto("borrar_educando.con_actividad"));
            aviso.className = "aviso-borrar-educando";
            paso.appendChild(aviso);
        }

        if (datos.tutores_sin_educandos.length) {
            const grupo = document.createElement("fieldset");
            grupo.className = "grupo-alta-ficha";
            grupo.append(this.elemento("legend", idioma.texto("borrar_educando.tutores")),
                ...datos.tutores_sin_educandos.map((tutor) => {
                    const etiqueta = document.createElement("label");
                    etiqueta.className = "casilla-alta-ficha";
                    const casilla = document.createElement("input");
                    casilla.type = "checkbox";
                    casilla.name = "tutores";
                    casilla.value = tutor.id;
                    etiqueta.append(casilla, idioma.texto("configuracion.tutor_vencido", tutor));
                    return etiqueta;
                }));
            paso.appendChild(grupo);
        }

        const campo = document.createElement("div");
        campo.className = "campo";
        const etiqueta = this.elemento("label", idioma.texto("borrar_educando.escribe", {nombre: datos.nombre}));
        etiqueta.htmlFor = "borrar-educando-nombre";
        const nombre = document.createElement("input");
        nombre.id = "borrar-educando-nombre";
        nombre.type = "text";
        nombre.autocomplete = "off";
        nombre.required = true;
        campo.append(etiqueta, nombre);

        const borrar = this.elemento("button", idioma.texto("borrar_educando.boton"));
        borrar.type = "submit";
        borrar.className = "boton boton-borrar";
        borrar.disabled = true;
        const cancelar = this.elemento("button", idioma.texto("comun.cancelar"));
        cancelar.type = "button";
        cancelar.className = "boton boton-cancelar";
        cancelar.onclick = () => this.formulario.cerrar();
        const acciones = document.createElement("div");
        acciones.className = "acciones-formulario";
        acciones.append(borrar, cancelar);
        paso.append(campo, acciones);

        nombre.oninput = () => {
            borrar.disabled = this.simplificar(nombre.value) !== this.simplificar(datos.nombre);
        };
        paso.onsubmit = (evento) => {
            evento.preventDefault();
            borrar.disabled = true;
            this.utilidades.enviarJson(IngeriarBorradoEducando.RUTA, {
                id,
                nombre: datos.nombre,
                tutores: Array.from(paso.querySelectorAll("[name=tutores]:checked")).map((casilla) => Number(casilla.value))
            }).then(() => Promise.resolve(this.formulario.alGuardar()))
                .then(() => this.formulario.cerrar())
                .catch((error) => {
                    borrar.disabled = false;
                    alert(error.message);
                });
        };
        this.formulario.contenedor.replaceChildren(
            this.utilidades.crearCabeceraModal(idioma.texto("borrar_educando.titulo")), paso);
        this.formulario.contenedor.scrollTop = 0;
        nombre.focus();
    }

    // Al escribir el nombre no cuentan las mayúsculas, las tildes ni los espacios de más.
    simplificar(texto) {
        return texto.normalize("NFD").replace(/\p{M}/gu, "").replace(/\s+/g, " ").trim().toLowerCase();
    }

    elemento(etiqueta, texto) {
        const elemento = document.createElement(etiqueta);
        elemento.textContent = texto;
        return elemento;
    }

    parrafo(texto) {
        return this.elemento("p", texto);
    }
}
