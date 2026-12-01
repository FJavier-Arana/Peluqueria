// Muestra como botones las horas libres de un peluquero en el día elegido.
// cfg: { cont, fecha, peluquero: () => id, escuchar: [elementos], excluir: id_cita, elegida: 'HH:MM' }
function montarHoras(cfg) {
    let ultima = 0;
    let elegida = cfg.elegida || '';

    function aviso(texto) {
        cfg.cont.innerHTML = '';
        const p = document.createElement('p');
        p.className = 'horas-aviso';
        p.textContent = texto;
        cfg.cont.appendChild(p);
    }

    async function cargar() {
        const marca = ++ultima;
        const id = cfg.peluquero();

        if (!id || !cfg.fecha.value) {
            aviso(!id ? 'Elige primero un peluquero.' : 'Elige un día para ver las horas libres.');
            return;
        }

        const actual = cfg.cont.querySelector('input:checked');
        if (actual) elegida = actual.value;

        let url = 'horas_libres.php?id_peluquero=' + encodeURIComponent(id)
            + '&fecha=' + encodeURIComponent(cfg.fecha.value);
        if (cfg.excluir) url += '&excluir=' + cfg.excluir;

        try {
            const libres = await (await fetch(url)).json();
            if (marca !== ultima) return;

            if (!libres.length) {
                aviso('No quedan horas libres ese día. Prueba con otro.');
                return;
            }

            cfg.cont.innerHTML = '';
            libres.forEach(function (h) {
                const etiqueta = document.createElement('label');
                etiqueta.className = 'hora';

                const radio = document.createElement('input');
                radio.type = 'radio';
                radio.name = 'hora';
                radio.value = h;
                radio.required = true;
                radio.checked = h === elegida;

                const texto = document.createElement('span');
                texto.textContent = h;

                etiqueta.append(radio, texto);
                cfg.cont.appendChild(etiqueta);
            });
        } catch (err) {
            if (marca === ultima) aviso('No se han podido cargar las horas. Recarga la página.');
        }
    }

    cfg.fecha.addEventListener('change', cargar);
    (cfg.escuchar || []).forEach(function (el) { el.addEventListener('change', cargar); });
    cargar();
}
