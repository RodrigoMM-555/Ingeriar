// E-51: capa de datos del inventario y de las listas de material (sin HTML). Guarda lo que
// devuelve la API y calcula sobre ello: el árbol de ubicaciones, dónde está cada material y
// el reparto de una lista. La usan el inventario de escritorio (nucleo/inventario.js) y las
// pantallas del móvil (movil/inventario.js). El servidor comprueba el permiso
// inventario.gestionar en cada petición.
class IngeriarDatosInventario {
    constructor({utilidades}) {
        this.utilidades = utilidades;
        this.inventario = {ubicaciones: [], materiales: []};
        this.listas = [];
    }

    cargar() {
        return this.utilidades.obtenerJson("api/inventario.php?accion=datos")
            .then((datos) => {
                this.inventario = datos.inventario;
                this.listas = datos.listas;
                return this;
            });
    }

    // Envía una acción y se queda con los datos que devuelve el servidor.
    enviar(accion, datos) {
        return this.utilidades.enviarJson("api/inventario.php?accion=" + accion, datos)
            .then((respuesta) => {
                if (respuesta.inventario) {
                    this.inventario = respuesta.inventario;
                }
                if (respuesta.listas) {
                    this.listas = respuesta.listas;
                }
                return respuesta;
            });
    }

    // ---------- Árbol de ubicaciones ----------

    ubicacion(id) {
        return this.inventario.ubicaciones.find((ubicacion) => ubicacion.id === id);
    }

    hijas(padre) {
        return this.inventario.ubicaciones
            .filter((ubicacion) => ubicacion.padre === padre)
            .sort((a, b) => a.nombre.localeCompare(b.nombre, idioma.local()));
    }

    // «Trastero › Zona A › Estantería 1»
    ruta(id) {
        const partes = [];
        let actual = this.ubicacion(id);
        while (actual) {
            partes.unshift(actual.nombre);
            actual = this.ubicacion(actual.padre);
        }
        return partes.join(" › ") || idioma.texto("inventario.ubicacion_borrada");
    }

    // La ubicación y todas las que tiene dentro.
    descendientes(id) {
        return [id, ...this.hijas(id).flatMap((hija) => this.descendientes(hija.id))];
    }

    // Todas las ubicaciones ordenadas como en el árbol, con su ruta.
    ubicacionesOrdenadas(padre = null) {
        return this.hijas(padre).flatMap((ubicacion) => [
            {id: ubicacion.id, ruta: this.ruta(ubicacion.id)},
            ...this.ubicacionesOrdenadas(ubicacion.id)
        ]);
    }

    // Lo que hay dentro de una ubicación, contando las de dentro: {ubicaciones, materiales}.
    contenido(id) {
        const dentro = new Set(this.descendientes(id));
        return {
            ubicaciones: dentro.size - 1,
            materiales: this.inventario.materiales.filter((material) => material.existencias.some(
                (existencia) => dentro.has(existencia.ubicacion) && existencia.cantidad > 0
            )).length
        };
    }

    // ---------- Material ----------

    material(id) {
        return this.inventario.materiales.find((material) => material.id === id);
    }

    total(material) {
        return material.existencias.reduce((suma, existencia) => suma + existencia.cantidad, 0);
    }

    // Existencias con algo, ordenadas como el árbol.
    existencias(material) {
        const orden = this.ubicacionesOrdenadas().map((opcion) => opcion.id);
        return material.existencias
            .filter((existencia) => existencia.cantidad > 0)
            .sort((a, b) => orden.indexOf(a.ubicacion) - orden.indexOf(b.ubicacion));
    }

    // Materiales con existencias en una ubicación (sin contar las de dentro), por nombre.
    materialesEn(ubicacionId) {
        return this.inventario.materiales
            .map((material) => ({
                material,
                cantidad: material.existencias.find((existencia) => existencia.ubicacion === ubicacionId)?.cantidad || 0
            }))
            .filter((elemento) => elemento.cantidad > 0)
            .sort((a, b) => a.material.nombre.localeCompare(b.material.nombre, idioma.local()));
    }

    // Materiales cuyo nombre contiene el texto y, si se da, con algo en la ubicación o dentro.
    buscar(texto, ubicacionId = null) {
        const minusculas = String(texto || "").trim().toLowerCase();
        const dentro = ubicacionId ? new Set(this.descendientes(ubicacionId)) : null;
        return this.inventario.materiales
            .filter((material) => !minusculas || material.nombre.toLowerCase().includes(minusculas))
            .filter((material) => !dentro || material.existencias.some(
                (existencia) => dentro.has(existencia.ubicacion) && existencia.cantidad > 0
            ))
            .sort((a, b) => a.nombre.localeCompare(b.nombre, idioma.local()));
    }

    // ---------- Listas de material ----------

    lista(id) {
        return this.listas.find((lista) => lista.id === id);
    }

    // Listas de las salidas o plantillas, de la última cambiada a la más antigua.
    listasDe(esPlantilla) {
        return this.listas.filter((lista) => Boolean(lista.es_plantilla) === esPlantilla)
            .sort((a, b) => String(b.actualizada).localeCompare(String(a.actualizada)));
    }

    // Copia de trabajo de una lista con el reparto recalculado con lo que hay ahora. Si ya
    // se ha empezado a recoger (tiene marcas), se mantiene el reparto guardado: así todos
    // ven lo mismo aunque cambie el inventario (E-51).
    copiaDeTrabajo(lista) {
        const copia = structuredClone(lista);
        const fijo = this.enRecogida(copia);
        copia.lineas.forEach((linea) => {
            linea.preferidas = linea.preferidas || [];
            linea.tomas = linea.tomas || [];
            if (!fijo) {
                this.repartir(linea);
            }
        });
        return copia;
    }

    // ---------- Marcas de recogida (E-51) ----------

    // Las claves son las mismas que comprueba el servidor (server/api/inventario.php).
    claveCoger(materialId, ubicacionId) {
        return "coger:" + materialId + "@" + ubicacionId;
    }

    claveComprar(compra) {
        // El nombre tal como lo guarda el servidor (ya sin espacios a los lados).
        return compra.material ? "comprar:" + compra.material : "compra:" + compra.nombre;
    }

    // Marca de una clave ({por, fecha}) o null. Las plantillas no se marcan.
    marca(lista, clave) {
        const recogida = lista.recogida;
        return recogida && !Array.isArray(recogida) && Object.hasOwn(recogida, clave) ? recogida[clave] : null;
    }

    enRecogida(lista) {
        return Boolean(lista.recogida) && Object.keys(lista.recogida).length > 0;
    }

    // Todo lo que se puede marcar: cada «coger» y cada compra, con su clave.
    marcables(lista) {
        return [
            ...lista.lineas.flatMap((linea) => linea.tomas
                .filter((toma) => Number(toma.cantidad) > 0)
                .map((toma) => this.claveCoger(linea.material, toma.ubicacion))),
            ...this.compras(lista).map((compra) => this.claveComprar(compra))
        ];
    }

    // {hechas, total}: cuánto de la lista está ya cogido o comprado.
    progreso(lista) {
        const claves = this.marcables(lista);
        return {hechas: claves.filter((clave) => this.marca(lista, clave)).length, total: claves.length};
    }

    // Marca o desmarca en el servidor. Con la primera marca se envía el reparto que se ve,
    // para que quede fijo. Devuelve la lista guardada.
    marcar(lista, clave, marcado) {
        const datos = {id: lista.id, clave, marcado};
        if (!this.enRecogida(lista)) {
            datos.tomas = Object.fromEntries(lista.lineas.map((linea) => [linea.material, linea.tomas]));
        }
        return this.enviar("marcar_lista", datos).then(() => this.lista(lista.id));
    }

    lineaDe(lista, materialId) {
        return lista.lineas.find((linea) => linea.material === materialId);
    }

    cogido(linea) {
        return linea.tomas.reduce((suma, toma) => suma + Number(toma.cantidad || 0), 0);
    }

    aComprar(linea) {
        return Math.max(0, Number(linea.necesarios || 0) - this.cogido(linea));
    }

    // Reparto automático (E-15): primero las ubicaciones elegidas arrastrando (la última
    // elegida, delante) y después donde más hay. Lo que no se cubre va a «Hay que comprar».
    repartir(linea) {
        const material = this.material(linea.material);
        const preferidas = linea.preferidas || [];
        const orden = (ubicacion) => {
            const posicion = preferidas.indexOf(ubicacion);
            return posicion === -1 ? preferidas.length : posicion;
        };
        const existencias = (material?.existencias || [])
            .filter((existencia) => existencia.cantidad > 0 && this.ubicacion(existencia.ubicacion))
            .sort((a, b) => orden(a.ubicacion) - orden(b.ubicacion) || b.cantidad - a.cantidad ||
                this.ruta(a.ubicacion).localeCompare(this.ruta(b.ubicacion), idioma.local()));
        let resto = Number(linea.necesarios || 0);
        linea.tomas = [];
        existencias.forEach((existencia) => {
            const cantidad = Math.min(resto, existencia.cantidad);
            if (cantidad > 0) {
                linea.tomas.push({ubicacion: existencia.ubicacion, cantidad});
                resto -= cantidad;
            }
        });
    }

    // Pone lo que se necesita de un material (lo añade si no estaba) y lo reparte.
    necesitar(lista, material, cantidad, ubicacionId = null) {
        let linea = this.lineaDe(lista, material.id);
        if (!linea) {
            linea = {material: material.id, nombre: material.nombre, necesarios: 0, tomas: [], preferidas: []};
            lista.lineas.push(linea);
        }
        linea.necesarios = cantidad;
        if (ubicacionId) {
            linea.preferidas = [ubicacionId, ...linea.preferidas.filter((id) => id !== ubicacionId)];
        }
        this.repartir(linea);
        return linea;
    }

    // Qué coger, agrupado por ubicación para recogerlo de una vez:
    // [{ruta, ubicacion, cosas: [{nombre, cantidad}]}], por ruta.
    porUbicacion(lista) {
        const grupos = {};
        lista.lineas.forEach((linea) => linea.tomas.forEach((toma) => {
            if (Number(toma.cantidad) > 0) {
                const ruta = this.ruta(toma.ubicacion);
                (grupos[ruta] ??= {ruta, ubicacion: toma.ubicacion, cosas: []}).cosas
                    .push({nombre: linea.nombre, cantidad: Number(toma.cantidad), material: linea.material});
            }
        }));
        return Object.values(grupos).sort((a, b) => a.ruta.localeCompare(b.ruta, idioma.local()));
    }

    // Lo que falta (más de lo que hay) y lo que no está en el inventario:
    // [{nombre, cantidad, motivo}].
    compras(lista) {
        return [
            ...lista.lineas.filter((linea) => this.aComprar(linea) > 0).map((linea) => {
                const material = this.material(linea.material);
                const motivo = !material ? idioma.texto("inventario.ya_no_esta")
                    : this.total(material) === 0 ? idioma.texto("inventario.no_queda")
                        : idioma.texto("inventario.solo_hay", {n: this.cogido(linea)});
                return {nombre: linea.nombre, cantidad: this.aComprar(linea), motivo, material: linea.material};
            }),
            ...lista.compras.filter((compra) => Number(compra.cantidad) > 0)
                .map((compra) => ({nombre: compra.nombre, cantidad: Number(compra.cantidad), motivo: idioma.texto("inventario.no_esta")}))
        ];
    }
}
