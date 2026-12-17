        function iniciarBusquedaPasajeros(buscarId, tablaId, mensajeId, modalId) {
            const buscar = document.getElementById(buscarId);
            const tabla = document.getElementById(tablaId);
            const cuerpo = tabla.tBodies[0];
            buscar.value = '';
            let actualizar;
            let ajustarColumnas = () => {};
            if (window.jQuery && jQuery.fn.DataTable) {
                jQuery.fn.dataTable.ext.search.push(settings =>
                    settings.nTable !== tabla || buscar.value.trim() !== ''
                );
                const tablaPasajeros = jQuery(tabla).DataTable({
                    pageLength: 5,
                    autoWidth: false,
                    dom: 'rtip',
                    columnDefs: [{ targets: 2, orderable: false, searchable: false }],
                    language: {
                        emptyTable: 'No hay pasajeros registrados',
                        info: 'Mostrando _START_ a _END_ de _TOTAL_ pasajeros',
                        infoEmpty: 'Mostrando 0 pasajeros',
                        infoFiltered: '(filtrado de _MAX_ pasajeros)',
                        search: 'Buscar:',
                        zeroRecords: 'Ingrese una búsqueda o revise los datos ingresados.',
                        paginate: { first: 'Primero', last: 'Último', next: 'Siguiente', previous: 'Anterior' }
                    }
                });
                actualizar = () => tablaPasajeros.search(buscar.value).draw();
                ajustarColumnas = () => tablaPasajeros.columns.adjust();
            } else {
                document.getElementById(mensajeId).textContent =
                    'No se pudo cargar DataTables; la búsqueda se mostrará sin paginación.';
                actualizar = () => {
                    const terminos = buscar.value.trim().toLocaleLowerCase('es').split(/\s+/).filter(Boolean);
                    Array.from(cuerpo.rows).forEach(fila => {
                        const texto = `${fila.cells[0].textContent} ${fila.cells[1].textContent}`.toLocaleLowerCase('es');
                        fila.hidden = !terminos.length || !terminos.every(termino => texto.includes(termino));
                    });
                };
                actualizar();
            }
            buscar.addEventListener('input', actualizar);
            if (window.jQuery && typeof jQuery.fn.modal === 'function') {
                jQuery(`#${modalId}`).on('shown.bs.modal', function () {
                    buscar.value = '';
                    actualizar();
                    ajustarColumnas();
                });
            }
            cuerpo.hidden = false;
        }
