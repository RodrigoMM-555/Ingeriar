// Instalador interactivo (E-11).
// Pasos: 1 base de datos y modo · 2 tablas (asistente) o archivo schema.sql ·
// 3 datos iniciales y primer administrador · 4 revisar el SQL e instalar.
// El servidor (api/instalar.php) valida el modelo y genera el SQL; aquí solo se edita.
const TIPOS = ["VARCHAR", "CHAR", "INT", "SMALLINT", "TINYINT", "DECIMAL", "DATE", "DATETIME", "TIME",
    "BOOLEAN", "TEXT", "MEDIUMTEXT", "ENUM"];
const ACCIONES_FK = ["RESTRICT", "CASCADE", "SET NULL", "NO ACTION"];

const instalador = {
    estado: null,
    paso: 1,
    modo: "asistente",
    token: "",
    modelo: {tablas: []},
    archivoSql: null,
    semillas: [],
    administrador: {nombre: "", apellidos: "", email: "", telefono: "", contrasena: ""},
    sql: ""
};

function crear(etiqueta, propiedades = {}, ...hijos) {
    const elemento = document.createElement(etiqueta);
    Object.entries(propiedades).forEach(([clave, valor]) => {
        if (clave === "dataset") {
            Object.assign(elemento.dataset, valor);
        } else if (clave in elemento) {
            elemento[clave] = valor;
        } else {
            elemento.setAttribute(clave, valor);
        }
    });
    hijos.flat().forEach((hijo) => elemento.append(hijo));
    return elemento;
}

function boton(texto, clase, accion) {
    return crear("button", {type: "button", className: "boton " + clase, textContent: texto, onclick: accion});
}

// E-50: botón × (icono de nucleo/iconos.js) para quitar una fila; antes no tenía nombre accesible.
function botonQuitar(etiqueta, accion) {
    const quitar = iconos.ponerEn(boton("", "boton-mini boton-mini-borrar", accion), "cerrar");
    quitar.setAttribute("aria-label", etiqueta);
    quitar.title = etiqueta;
    return quitar;
}

function peticion(accion, opciones = {}) {
    return fetch("api/instalar.php?accion=" + accion, opciones).then((respuesta) =>
        respuesta.json().then((datos) => {
            if (!respuesta.ok || datos.error) {
                throw new Error(datos.error || idioma.texto("instalador.error_http", {estado: respuesta.status}));
            }
            return datos;
        })
    );
}

function enviarJson(accion, datos) {
    return peticion(accion, {
        method: "POST",
        headers: {"Content-Type": "application/json"},
        body: JSON.stringify({...datos, token: instalador.token})
    });
}

function descargar(nombre, contenido, tipo) {
    const enlace = crear("a", {href: URL.createObjectURL(new Blob([contenido], {type: tipo})), download: nombre});
    document.body.appendChild(enlace);
    enlace.click();
    enlace.remove();
}

// ---------- Pasos ----------

// [número, clave del texto en instalador.*]
const PASOS = [
    [1, "paso_base"],
    [2, "paso_tablas"],
    [3, "paso_datos"],
    [4, "paso_revisar"]
];

function pintar() {
    const lista = document.querySelector("#pasos-instalador");
    lista.replaceChildren(...PASOS.map(([numero, clave]) => crear("li", {
        className: numero === instalador.paso ? "activo" : (numero < instalador.paso ? "hecho" : ""),
        textContent: idioma.texto("instalador." + clave),
        "aria-current": numero === instalador.paso ? "step" : "false"
    })));
    const contenedor = document.querySelector("#paso-instalador");
    contenedor.replaceChildren(
        [null, pasoBase, instalador.modo === "asistente" ? pasoTablas : pasoArchivo, pasoDatos, pasoRevisar][instalador.paso]()
    );
}

function irA(paso) {
    instalador.paso = paso;
    pintar();
    window.scrollTo(0, 0);
}

function navegacion(anterior, siguiente, textoSiguiente = idioma.texto("instalador.siguiente")) {
    return crear("div", {className: "navegacion-instalador"},
        anterior ? boton(idioma.texto("instalador.anterior"), "boton-cancelar", anterior) : "",
        siguiente ? boton(idioma.texto("instalador.con_flecha", {texto: textoSiguiente}), "boton-crear", siguiente) : "");
}

function pasoBase() {
    const caja = crear("div");
    caja.append(
        crear("h2", {textContent: idioma.texto("instalador.base_titulo")}),
        crear("p", {textContent: idioma.texto("instalador.base_ayuda", {base: instalador.estado.base})})
    );
    if (instalador.estado.token_requerido) {
        const token = crear("input", {type: "password", value: instalador.token, autocomplete: "off"});
        token.oninput = () => {
            instalador.token = token.value;
        };
        caja.append(crear("label", {className: "campo"}, idioma.texto("instalador.token"), verContrasena.poner(token)));
    }
    const opciones = crear("fieldset", {className: "campo"}, crear("legend", {textContent: idioma.texto("instalador.como_tablas")}));
    [["asistente", idioma.texto("instalador.modo_asistente")],
        ["archivo", idioma.texto("instalador.modo_archivo")]].forEach(([valor, texto]) => {
        const radio = crear("input", {type: "radio", name: "modo", value: valor, checked: instalador.modo === valor});
        radio.onchange = () => {
            instalador.modo = valor;
        };
        opciones.append(crear("label", {className: "opcion-instalador"}, radio, " " + texto));
    });
    caja.append(opciones, navegacion(null, () => {
        if (instalador.modo === "asistente" && instalador.modelo.tablas.length === 0) {
            cargarModeloIngeriar().then(() => irA(2));
        } else {
            irA(2);
        }
    }));
    return caja;
}

function cargarModeloIngeriar() {
    return peticion("modelo&token=" + encodeURIComponent(instalador.token))
        .then((modelo) => {
            instalador.modelo = modelo;
        })
        .catch((error) => alert(error.message));
}

// ---------- Paso 2: asistente de tablas ----------

function pasoTablas() {
    const caja = crear("div");
    caja.append(
        crear("h2", {textContent: idioma.texto("instalador.tablas_titulo")}),
        crear("p", {textContent: idioma.texto("instalador.tablas_ayuda")})
    );
    const archivoJson = crear("input", {type: "file", accept: "application/json,.json", hidden: true});
    archivoJson.onchange = () => {
        const lector = new FileReader();
        lector.onload = () => {
            try {
                const modelo = JSON.parse(lector.result);
                if (!Array.isArray(modelo.tablas)) {
                    throw new Error(idioma.texto("instalador.sin_tablas"));
                }
                instalador.modelo = modelo;
                pintar();
            } catch (error) {
                alert(idioma.texto("instalador.modelo_no_valido", {error: error.message}));
            }
        };
        lector.readAsText(archivoJson.files[0]);
    };
    caja.append(crear("div", {className: "herramientas-instalador"},
        boton(idioma.texto("instalador.cargar_modelo"), "boton-editar", () => {
            if (confirm(idioma.texto("instalador.confirmar_sustituir"))) {
                cargarModeloIngeriar().then(pintar);
            }
        }),
        boton(idioma.texto("instalador.descargar_modelo"), "boton-descargar", () =>
            descargar("modelo-ingeriar.json", JSON.stringify(instalador.modelo, null, 2), "application/json")),
        boton(idioma.texto("instalador.cargar_json"), "boton-cancelar", () => archivoJson.click()),
        archivoJson,
        boton(idioma.texto("instalador.nueva_tabla"), "boton-crear", () => {
            const nombre = prompt(idioma.texto("instalador.nombre_tabla_pregunta"));
            if (nombre) {
                instalador.modelo.tablas.push({
                    nombre, clave_primaria: ["id"], unicos: [], indices: [], foraneas: [],
                    columnas: [{nombre: "id", tipo: "INT", sin_signo: true, nulo: false, auto: true, defecto: null}]
                });
                pintar();
            }
        })
    ));
    instalador.modelo.tablas.forEach((tabla, indice) => caja.append(editorTabla(tabla, indice)));
    caja.append(navegacion(() => irA(1), () => irA(3)));
    return caja;
}

function editorTabla(tabla, indice) {
    const detalles = crear("details", {className: "tabla-instalador"});
    const resumen = crear("summary", {textContent: idioma.texto(
        tabla.foraneas.length ? "instalador.resumen_tabla_foraneas" : "instalador.resumen_tabla",
        {
            tabla: tabla.nombre,
            columnas: idioma.texto("instalador.n_columnas", {n: tabla.columnas.length}),
            foraneas: idioma.texto("instalador.n_foraneas", {n: tabla.foraneas.length})
        }
    )});
    detalles.append(resumen);

    const nombre = crear("input", {value: tabla.nombre, "aria-label": idioma.texto("instalador.nombre_tabla")});
    nombre.onchange = () => {
        tabla.nombre = nombre.value.trim();
        pintar();
    };
    detalles.append(crear("div", {className: "fila-instalador"},
        crear("label", {}, idioma.texto("instalador.nombre") + " ", nombre),
        boton(idioma.texto("instalador.borrar_tabla"), "boton-borrar", () => {
            if (confirm(idioma.texto("instalador.confirmar_quitar_tabla", {tabla: tabla.nombre}))) {
                instalador.modelo.tablas.splice(indice, 1);
                pintar();
            }
        })));

    // Columnas
    const cuerpo = crear("tbody");
    tabla.columnas.forEach((columna, posicion) => cuerpo.append(filaColumna(tabla, columna, posicion)));
    detalles.append(crear("div", {className: "contenedor-tabla-roles"}, crear("table", {className: "tabla-roles tabla-columnas"},
        crear("thead", {}, crear("tr", {}, ...["columna", "tipo", "longitud", "nulo", "defecto",
            "clave", "auto", "unico", "sin_signo"].map((clave) => idioma.texto("instalador.columna_" + clave))
            .concat("").map((texto) => crear("th", {textContent: texto, scope: "col"})))),
        cuerpo)));
    detalles.append(boton(idioma.texto("instalador.nueva_columna"), "boton-cancelar", () => {
        tabla.columnas.push({nombre: "columna_" + (tabla.columnas.length + 1), tipo: "VARCHAR", longitud: 100,
            nulo: true, auto: false, sin_signo: false, defecto: null});
        pintar();
    }));

    // Índices únicos compuestos
    const unicos = crear("input", {
        value: tabla.unicos.filter((u) => u.length > 1).map((u) => u.join(",")).join("; "),
        placeholder: idioma.texto("instalador.unicos_ejemplo"),
        "aria-label": idioma.texto("instalador.unicos_aria")
    });
    unicos.onchange = () => {
        const simples = tabla.unicos.filter((u) => u.length === 1);
        const compuestos = unicos.value.split(";").map((u) => u.split(",").map((c) => c.trim()).filter(Boolean))
            .filter((u) => u.length > 1);
        tabla.unicos = [...simples, ...compuestos];
    };
    detalles.append(crear("label", {className: "campo"}, idioma.texto("instalador.unicos"), unicos));

    // Claves foráneas
    detalles.append(crear("h4", {textContent: idioma.texto("instalador.foraneas")}));
    tabla.foraneas.forEach((foranea, posicion) => detalles.append(filaForanea(tabla, foranea, posicion)));
    detalles.append(boton(idioma.texto("instalador.nueva_foranea"), "boton-cancelar", () => {
        tabla.foraneas.push({columna: tabla.columnas[0]?.nombre || "", tabla: instalador.modelo.tablas[0]?.nombre || "",
            referencia: "id", al_borrar: "RESTRICT", al_actualizar: "CASCADE", nombre: null});
        pintar();
        detalles.open = true;
    }));
    return detalles;
}

function filaColumna(tabla, columna, posicion) {
    const fila = crear("tr");
    const celda = (...hijos) => fila.append(crear("td", {}, ...hijos));
    const texto = (valor, alCambiar, etiqueta) => {
        const campo = crear("input", {value: valor ?? "", "aria-label": etiqueta, size: 12});
        campo.onchange = () => alCambiar(campo.value);
        return campo;
    };
    const casilla = (marcada, alCambiar, etiqueta) => {
        const campo = crear("input", {type: "checkbox", checked: Boolean(marcada), "aria-label": etiqueta});
        campo.onchange = () => alCambiar(campo.checked);
        return campo;
    };
    celda(texto(columna.nombre, (valor) => {
        const anterior = columna.nombre;
        columna.nombre = valor.trim();
        tabla.clave_primaria = tabla.clave_primaria.map((c) => c === anterior ? columna.nombre : c);
    }, idioma.texto("instalador.nombre_columna")));
    const tipo = crear("select", {"aria-label": idioma.texto("instalador.tipo_de", {columna: columna.nombre})},
        ...TIPOS.map((t) => crear("option", {value: t, textContent: t})));
    tipo.value = columna.tipo;
    tipo.onchange = () => {
        columna.tipo = tipo.value;
        pintar();
    };
    celda(tipo);
    if (["VARCHAR", "CHAR"].includes(columna.tipo)) {
        celda(texto(columna.longitud ?? 100, (v) => {
            columna.longitud = parseInt(v, 10) || 1;
        }, idioma.texto("instalador.longitud")));
    } else if (columna.tipo === "DECIMAL") {
        celda(texto((columna.precision ?? 10) + "," + (columna.escala ?? 2), (v) => {
            const [precision, escala] = v.split(",").map((n) => parseInt(n, 10));
            columna.precision = precision || 10;
            columna.escala = escala || 0;
        }, idioma.texto("instalador.precision")));
    } else if (columna.tipo === "ENUM") {
        celda(texto((columna.valores || []).join(","), (v) => {
            columna.valores = v.split(",").map((valor) => valor.trim()).filter(Boolean);
        }, idioma.texto("instalador.valores_enum")));
    } else {
        celda("");
    }
    celda(casilla(columna.nulo, (v) => {
        columna.nulo = v;
    }, idioma.texto("instalador.admite_nulo")));
    celda(texto(columna.defecto === null || columna.defecto === undefined ? "" : String(columna.defecto), (v) => {
        columna.defecto = v === "" ? null : v;
    }, idioma.texto("instalador.valor_defecto")));
    celda(casilla(tabla.clave_primaria.includes(columna.nombre), (v) => {
        tabla.clave_primaria = v
            ? [...tabla.clave_primaria, columna.nombre]
            : tabla.clave_primaria.filter((c) => c !== columna.nombre);
    }, idioma.texto("instalador.clave_primaria")));
    celda(casilla(columna.auto, (v) => {
        columna.auto = v;
    }, "AUTO_INCREMENT"));
    const esUnico = tabla.unicos.some((u) => u.length === 1 && u[0] === columna.nombre);
    celda(casilla(esUnico, (v) => {
        tabla.unicos = v
            ? [...tabla.unicos, [columna.nombre]]
            : tabla.unicos.filter((u) => !(u.length === 1 && u[0] === columna.nombre));
    }, idioma.texto("instalador.unico")));
    celda(["INT", "SMALLINT", "TINYINT"].includes(columna.tipo)
        ? casilla(columna.sin_signo, (v) => {
            columna.sin_signo = v;
        }, idioma.texto("instalador.sin_signo"))
        : "");
    celda(botonQuitar(idioma.texto("instalador.quitar_columna"), () => {
        tabla.columnas.splice(posicion, 1);
        tabla.clave_primaria = tabla.clave_primaria.filter((c) => c !== columna.nombre);
        pintar();
    }));
    return fila;
}

function filaForanea(tabla, foranea, posicion) {
    const selector = (opciones, valor, alCambiar, etiqueta) => {
        const campo = crear("select", {"aria-label": etiqueta}, ...opciones.map((o) => crear("option", {value: o, textContent: o})));
        campo.value = valor;
        campo.onchange = () => alCambiar(campo.value);
        return campo;
    };
    const destino = instalador.modelo.tablas.find((t) => t.nombre === foranea.tabla);
    return crear("div", {className: "fila-instalador fila-foranea"},
        selector(tabla.columnas.map((c) => c.nombre), foranea.columna, (v) => {
            foranea.columna = v;
        }, idioma.texto("instalador.columna")),
        " → ",
        selector(instalador.modelo.tablas.map((t) => t.nombre), foranea.tabla, (v) => {
            foranea.tabla = v;
            pintar();
        }, idioma.texto("instalador.tabla_destino")),
        " . ",
        selector((destino?.columnas || []).map((c) => c.nombre), foranea.referencia, (v) => {
            foranea.referencia = v;
        }, idioma.texto("instalador.columna_destino")),
        " ON DELETE ",
        selector(ACCIONES_FK, foranea.al_borrar, (v) => {
            foranea.al_borrar = v;
        }, idioma.texto("instalador.al_borrar")),
        " ON UPDATE ",
        selector(ACCIONES_FK, foranea.al_actualizar, (v) => {
            foranea.al_actualizar = v;
        }, idioma.texto("instalador.al_actualizar")),
        botonQuitar(idioma.texto("instalador.quitar_foranea"), () => {
            tabla.foraneas.splice(posicion, 1);
            pintar();
        }));
}

// ---------- Paso 2 (alternativo): subir schema.sql ----------

function pasoArchivo() {
    const archivo = crear("input", {type: "file", accept: ".sql,text/plain"});
    archivo.onchange = () => {
        instalador.archivoSql = archivo.files[0] || null;
    };
    return crear("div", {},
        crear("h2", {textContent: idioma.texto("instalador.archivo_titulo")}),
        crear("p", {textContent: idioma.texto("instalador.archivo_ayuda")}),
        crear("label", {className: "campo"}, idioma.texto("instalador.archivo"), archivo),
        instalador.archivoSql
            ? crear("p", {textContent: idioma.texto("instalador.elegido", {nombre: instalador.archivoSql.name})})
            : "",
        navegacion(() => irA(1), () => {
            if (!instalador.archivoSql) {
                alert(idioma.texto("instalador.elige_archivo"));
                return;
            }
            irA(3);
        }));
}

// ---------- Paso 3: datos iniciales y administrador ----------

function pasoDatos() {
    const caja = crear("div");
    caja.append(crear("h2", {textContent: idioma.texto("instalador.datos_titulo")}));
    const semillas = crear("fieldset", {className: "campo"}, crear("legend", {textContent: idioma.texto("instalador.datos")}));
    instalador.estado.semillas.forEach((semilla) => {
        const casilla = crear("input", {type: "checkbox", checked: instalador.semillas.includes(semilla.codigo)});
        casilla.onchange = () => {
            instalador.semillas = casilla.checked
                ? [...instalador.semillas, semilla.codigo]
                : instalador.semillas.filter((codigo) => codigo !== semilla.codigo);
        };
        semillas.append(crear("label", {className: "opcion-instalador"}, casilla, " " + semilla.nombre));
    });
    if (instalador.modo === "archivo") {
        semillas.append(crear("small", {textContent: idioma.texto("instalador.datos_ya_incluidos")}));
    }
    caja.append(semillas);

    const administrador = crear("fieldset", {className: "campo"},
        crear("legend", {textContent: idioma.texto("instalador.administrador")}));
    [["nombre", "text"], ["apellidos", "text"], ["email", "email"], ["telefono", "tel"], ["contrasena", "password"]]
        .forEach(([clave, tipo]) => {
            const texto = idioma.texto("instalador.admin_" + clave);
            const campo = crear("input", {type: tipo, value: instalador.administrador[clave],
                autocomplete: tipo === "password" ? "new-password" : "off"});
            campo.oninput = () => {
                instalador.administrador[clave] = campo.value;
            };
            administrador.append(crear("label", {className: "campo"}, texto,
                tipo === "password" ? verContrasena.poner(campo) : campo));
        });
    caja.append(administrador, navegacion(() => irA(2), () => irA(4)));
    return caja;
}

// ---------- Paso 4: revisar e instalar ----------

function pasoRevisar() {
    const caja = crear("div");
    caja.append(crear("h2", {textContent: idioma.texto("instalador.revisar_titulo")}));
    const resultado = crear("div", {className: "resultado-instalador"});
    if (instalador.modo === "asistente") {
        const vista = crear("pre", {className: "sql-instalador", textContent: idioma.texto("instalador.generando")});
        enviarJson("vista_previa", {modelo: instalador.modelo})
            .then((datos) => {
                instalador.sql = datos.sql;
                vista.textContent = datos.sql;
            })
            .catch((error) => {
                vista.textContent = "";
                resultado.replaceChildren(crear("p", {className: "aviso-error", textContent: error.message}));
            });
        caja.append(
            crear("p", {textContent: idioma.texto("instalador.sql_ayuda")}),
            vista,
            boton(idioma.texto("instalador.descargar_sql"), "boton-descargar", () => descargar("schema.sql", instalador.sql, "text/plain"))
        );
    } else {
        caja.append(crear("p", {textContent: idioma.texto("instalador.se_ejecutara", {archivo: instalador.archivoSql.name})}));
    }
    caja.append(crear("p", {textContent: idioma.texto("instalador.resumen", {
        semillas: instalador.semillas.length ? instalador.semillas.join(", ") : idioma.texto("instalador.ninguno"),
        administrador: instalador.administrador.email || idioma.texto("instalador.no_se_crea")
    })}));
    const instalar = boton(idioma.texto("instalador.instalar"), "boton-crear", () => {
        if (!confirm(idioma.texto("instalador.confirmar_instalar", {base: instalador.estado.base}))) {
            return;
        }
        instalar.disabled = true;
        let promesa;
        if (instalador.modo === "asistente") {
            promesa = enviarJson("instalar", {modelo: instalador.modelo, semillas: instalador.semillas,
                administrador: instalador.administrador});
        } else {
            const datos = new FormData();
            datos.append("archivo", instalador.archivoSql);
            datos.append("token", instalador.token);
            instalador.semillas.forEach((codigo) => datos.append("semillas[]", codigo));
            Object.entries(instalador.administrador).forEach(([clave, valor]) => datos.append("administrador[" + clave + "]", valor));
            promesa = peticion("instalar_sql", {method: "POST", body: datos});
        }
        promesa.then((datos) => {
            resultado.replaceChildren(crear("h3", {textContent: idioma.texto("instalador.completada")}),
                crear("ul", {}, ...datos.mensajes.map((mensaje) => crear("li", {textContent: mensaje}))),
                crear("a", {className: "boton boton-crear", href: "login.html", textContent: idioma.texto("instalador.ir_login")}));
        }).catch((error) => {
            resultado.replaceChildren(crear("p", {className: "aviso-error", textContent: error.message}));
            instalar.disabled = false;
        });
    });
    caja.append(navegacion(() => irA(3), null), instalar, resultado);
    return caja;
}

// ---------- Dependencias del servidor (E-30) ----------

function faltaAlgoObligatorio(dependencias) {
    return Boolean(dependencias) && (Boolean(dependencias.php)
        || dependencias.extensiones.some((extension) => extension.obligatoria));
}

function hayDependenciasQueFaltan(dependencias) {
    return Boolean(dependencias) && (dependencias.extensiones.length > 0
        || dependencias.programas.length > 0 || dependencias.escritura.length > 0);
}

// Una línea por cada cosa que falta, con el paquete de Ubuntu y para qué sirve.
function listaDependencias(dependencias) {
    const lineas = [];
    if (dependencias.php) {
        lineas.push(idioma.texto("instalador.dependencia_php",
            {version: dependencias.php, minima: dependencias.php_minima}));
    }
    [...dependencias.extensiones, ...dependencias.programas].forEach((dependencia) => {
        lineas.push(idioma.texto("instalador.dependencia", {
            nombre: dependencia.codigo,
            paquete: dependencia.paquete,
            para: idioma.texto("instalador.dependencia_para." + dependencia.codigo)
        }));
    });
    dependencias.escritura.forEach((ruta) => {
        lineas.push(idioma.texto("instalador.dependencia_escritura", {ruta}));
    });
    return crear("ul", {className: "lista-dependencias"},
        lineas.map((linea) => crear("li", {textContent: linea})),
        crear("li", {className: "nota-dependencias", textContent: idioma.texto("instalador.dependencias_nota")}));
}

// ---------- Inicio ----------

// Primero los textos (si el fichero no carga, se ven las claves) y después el estado.
// E-36: el instalador no se traduce: siempre en castellano.
idioma.cargar("es").catch(() => {}).then(() => peticion("estado")).then((estado) => {
    instalador.estado = estado;
    instalador.semillas = estado.semillas.map((semilla) => semilla.codigo);
    const texto = document.querySelector("#estado-instalador");
    // E-30: sin PHP suficiente o sin una extensión obligatoria no se puede instalar.
    if (faltaAlgoObligatorio(estado.dependencias)) {
        texto.textContent = idioma.texto("instalador.dependencias_obligatorias");
        texto.className = "aviso-error";
        texto.after(listaDependencias(estado.dependencias));
        return;
    }
    if (!estado.puede_instalar) {
        texto.textContent = idioma.texto("instalador.ya_instalada");
        texto.className = "aviso-error";
        return;
    }
    texto.textContent = idioma.texto(estado.en_uso ? "instalador.en_uso" : "instalador.nueva");
    // E-30 (antes, E-22 solo con php-zip): lo que falta sin impedir la instalación.
    if (hayDependenciasQueFaltan(estado.dependencias)) {
        const aviso = crear("p", {className: "aviso-error", textContent: idioma.texto("instalador.dependencias_avisos")});
        texto.after(aviso);
        aviso.after(listaDependencias(estado.dependencias));
    }
    pintar();
}).catch((error) => {
    document.querySelector("#estado-instalador").textContent = error.message;
});
