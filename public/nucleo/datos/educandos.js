// E-48: capa de datos de los educandos para la interfaz móvil. Sin HTML. El servidor ya
// filtra: el tutor recibe solo a sus educandos y sin los datos de contacto de otras familias;
// monitores y administración reciben a todos con sus tutores (email y teléfono).
class IngeriarDatosEducandos {
    constructor({utilidades}) {
        this.utilidades = utilidades;
        this.educandos = [];
        this.nombresPermisos = {};
    }

    cargar() {
        return this.utilidades.obtenerJson("api/superapi.php?ruta=tabla&tabla=educandos")
            .then((datos) => {
                this.educandos = datos.registros || [];
                this.nombresPermisos = datos.permisos_educando || {};
                return this.educandos;
            });
    }

    buscar(id) {
        return this.educandos.find((educando) => String(educando.id) === String(id)) || null;
    }

    // Posición de una sección en el catálogo (<html data-secciones>, lo pone configuracion.js);
    // las que no están, al final.
    static ordenSeccion(codigo) {
        let orden = [];
        try {
            orden = JSON.parse(document.documentElement.dataset.secciones || "[]").map((seccion) => seccion.codigo);
        } catch (error) {
            orden = [];
        }
        const posicion = orden.indexOf(codigo);
        return posicion === -1 ? orden.length : posicion;
    }

    // Activos primero; dentro, por sección (orden del catálogo) y de menor a mayor edad
    // (fecha de nacimiento más reciente primero); a igual fecha, por apellidos.
    static ordenar(educandos) {
        return [...educandos].sort((a, b) =>
            Number(Boolean(a.fecha_baja)) - Number(Boolean(b.fecha_baja)) ||
            IngeriarDatosEducandos.ordenSeccion(a.seccion) - IngeriarDatosEducandos.ordenSeccion(b.seccion) ||
            String(b.naz || "").localeCompare(String(a.naz || "")) ||
            String(a.apellidos).localeCompare(String(b.apellidos), undefined, {numeric: true}) ||
            String(a.nombre).localeCompare(String(b.nombre), undefined, {numeric: true}));
    }

    // Filtro de la lista: sección (null = todas) y texto en nombre, apellidos o DNI.
    static filtrar(educandos, {seccion = null, texto = ""} = {}) {
        const buscado = texto.trim().toLocaleLowerCase();
        return educandos.filter((educando) =>
            (seccion === null || educando.seccion === seccion) &&
            (!buscado || [educando.nombre, educando.apellidos, educando.DNI]
                .filter(Boolean).join(" ").toLocaleLowerCase().includes(buscado)));
    }

    // Secciones que aparecen en la lista, en el orden del catálogo.
    static secciones(educandos) {
        return [...new Set(educandos.map((educando) => educando.seccion).filter(Boolean))]
            .sort((a, b) => IngeriarDatosEducandos.ordenSeccion(a) - IngeriarDatosEducandos.ordenSeccion(b));
    }

    // Permisos del educando (E-20): [{codigo, nombre, valor: true|false|null}].
    permisos(educando) {
        return Object.entries(this.nombresPermisos).map(([codigo, nombre]) => {
            const permiso = (educando.permisos || {})[codigo];
            return {
                codigo,
                nombre,
                valor: permiso && typeof permiso.concedido === "boolean" ? permiso.concedido : null
            };
        });
    }

    // Avisos de la ficha: baja, permisos denegados y, con sus documentos, lo que falta o hay
    // que corregir. Cada aviso es {clave, variables} para el texto.
    avisos(educando, documentos = null) {
        const avisos = [];
        if (educando.fecha_baja) {
            avisos.push({clave: "movil.aviso_baja", variables: {fecha: educando.fecha_baja}});
        }
        this.permisos(educando).filter((permiso) => permiso.valor === false).forEach((permiso) => {
            avisos.push({clave: "movil.aviso_no_autoriza", variables: {permiso: permiso.nombre}});
        });
        if (documentos) {
            const {obligatorios, entregados} = IngeriarDatosDocumentos.resumen(documentos);
            if (entregados < obligatorios) {
                avisos.push({clave: "movil.aviso_faltan_documentos", variables: {n: obligatorios - entregados}});
            }
            const corregir = documentos.filter((documento) => documento.entrega?.estado === "corregir").length;
            if (corregir) {
                avisos.push({clave: "movil.aviso_corregir_documentos", variables: {n: corregir}});
            }
        }
        return avisos;
    }
}
