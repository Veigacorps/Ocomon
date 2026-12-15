// function showCalendar(div, worker_id = '') {
function showCalendar(div, args) {

        let defaults = {
            client: ''
        }
        let params = {...defaults, ...args};

        let eventSources = [];
        
        eventSources.push({
            events: function(fetchInfo, successCallback, failureCallback) {
                $.ajax({
                    url: './get_calendar_events_warranties_expiring_dates.php',
                    type: 'POST',
                    dataType: 'json',
                    // Força a injeção do cabeçalho nesta requisição específica
                    headers: {
                        'X-CSRF-Token': params.csrfToken
                    },
                    extraParams: {
                        client: params.client,
                        function() {
                            return {
                                cachebuster: new Date().valueOf()
                            };
                        },
                    },
                    data: {
                        
                        // O FullCalendar envia start e end automaticamente na URL,
                        // mas na função customizada precisamos mapeá-los:
                        start: fetchInfo.startStr, 
                        end: fetchInfo.endStr,
                        cachebuster: new Date().valueOf()
                    },
                    success: function(response) {
                        // Repassa o array de eventos parseado para o FullCalendar renderizar
                        successCallback(response);
                    },
                    error: function() {
                        alert('there was an error while fetching events from: get_calendar_events_scheduled');
                        failureCallback();
                    }
                });
            }
        });
        
    
        let calendarEl = document.getElementById(div);
        let calendar = new FullCalendar.Calendar(calendarEl, {
            schedulerLicenseKey: 'GPL-My-Project-Is-Open-Source',
            themeSystem: 'bootstrap',
            // handleWindowResize: true,
            initialView: "dayGridMonth",
            eventDisplay: 'block',
            selectable: true,
            editable: true,
            dayMaxEventRows: 4, // for all non-TimeGrid views
            headerToolbar: {
                left: 'prev,next today',
                center: 'title',
                right: 'dayGridMonth,timeGridWeek,timeGridDay,listWeek'
            },
            height: 600,
            eventSources: eventSources,
            eventTimeFormat: { // like '14:30:00'
                hour: '2-digit',
                minute: '2-digit',
                meridiem: false
            },
            eventClick: function(info) {

                info.jsEvent.preventDefault(); // don't let the browser navigate

                $('#eventAssetId').val(info.event.id);
                $('#asset_type').text(info.event.extendedProps.asset_type);
                $('#calAssetId').text(info.event.id);
                $('#client').text(info.event.extendedProps.client);
                $('#unit').text(info.event.extendedProps.unit);
                $('#tag').text(info.event.extendedProps.tag);
                $('#purchase_date').text(info.event.extendedProps.purchase_date);
                $('#warranty_expire').text(info.event.extendedProps.expiring_date);
                $('#department').text(info.event.extendedProps.departamento);
                // $('#comment').html(info.event.extendedProps.comment);
                $('#comment').text(info.event.extendedProps.comment);

                $('#modalEvent').modal('show');

                // if (info.event.url) {
                //     window.open(info.event.url);
                // }
                
                // // change the border color just for fun
                // info.el.style.borderColor = 'red';
            },
            dateClick: function(info) {
                if (info.view.type == 'dayGridMonth') {
                    calendar.changeView('timeGridDay', info.dateStr);
                }
            },
            windowResize: function(arg) {
                calendar.updateSize();
            }

        });
        calendar.setOption('locale', 'pt-br');

        // calendar.refetchEvents();
        calendar.render();
        // calendar.next();

        return calendar;
        
        // calendar.updateSize();
    // });
}