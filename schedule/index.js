// 👤 Пользователь
import {
    state,
    setPermissionFlags,
    setCurrentModal,
    syncWindowFilters
} from './state.js';
import {
    initializeFilters,
    filterByCity,
    updateDestinationWarehouses
} from './filters.js';
import {
    renderStaticCalendar,
    changeMonth,
    fetchDataAndUpdateCalendar
} from './calendar.js';
import {
    fetchAndDisplayUpcoming,
    openSingleShipmentModal,
    setArchiveView
} from './upcoming.js';
import {
    openScheduleManagementModal,
    closeScheduleManagementModal,
    loadManagementSchedules,
    updateStatus,
    massManageSchedules,
    registerManagementCallbacks
} from './management.js';
import {
    addNewWarehouseAndRefresh,
    enterWarehouseEditMode,
    cancelWarehouseEdits,
    saveWarehouseEdits,
    confirmWarehouseDelete,
    addNewWarehouse,
    registerWarehouseCallbacks
} from './warehouses.js';
import {
    openImportModal,
    exportSchedule,
    showImportResultModal
} from './importExport.js';

const shipmentReportState = { includeActive: true, groupMode: 'date' };
// === schedule.js ===
//
// Файл, отвечающий за логику расписания:
// - вкладка "Ближайшие отправления" и "Календарь"
// - создание / редактирование расписания
// - функция createOrder не уводит на processing.html, а лишь закрывает окно
//   и вызывает openRequestFormModal (см. requestForm.js).



/**
 * Проверка, можно ли ещё создавать заявку (с учётом accept_deadline, если указано).
 */

function loadSchedule() {
    const dynamicContent = document.getElementById("dynamicContent");
    if (!dynamicContent) return;

    const canViewCalendar = (userRole === "admin");
    const canManageSchedules = (userRole === 'admin' || userRole === 'manager');
    setPermissionFlags({
        canCreate: canManageSchedules,
        canCreateSchedule: canManageSchedules,
        canCreateOrder: userRole !== 'client'
    });
    state.archiveView = false;
    syncWindowFilters();

    const html = `
        <div class="schedule-container">
            <h1 class="section-title">Расписание</h1>
            <div class="tab-header">
                <button class="tab-button active" id="tab-upcoming" onclick="switchTab('upcoming')">Ближайшие отправления</button>
                ${
                    canViewCalendar
                        ? `<button class="tab-button" id="tab-calendar" onclick="switchTab('calendar')">Календарь</button>`
                        : ""
                }
            </div>
            <div class="tab-content" id="tabContent-upcoming" style="display: block;">
                <div class="upcoming-shipments">
                    <h3>Ближайшие отправления</h3>
                    <div id="filterBlock"></div>
                    <div style="margin-top:10px;">
                        <button id="toggleArchiveBtn" class="secondary-button">Архив</button>
                    </div>
                    <div id="upcomingList" style="margin-top:10px;"></div>
                </div>
            </div>
            ${ canViewCalendar ? `
            <div class="tab-content" id="tabContent-calendar" style="display: none;">
                <div class="schedule-controls" id="calendarControls">
                    <div class="action-buttons">
                        ${ state.canCreateSchedule ? `
                            <button class="primary-button" onclick="showCreateForm()">
                                <i class="fas fa-plus"></i> Создать отправление
                            </button>
                            <div class="dropdown-excel">
                              <button class="excel-button" id="excelDropdownBtn" onclick="toggleExcelMenu()">📤 Excel <span id="excelArrow">▼</span></button>
                              <div class="excel-menu" id="excelMenu">
                                  <div onclick="exportSchedule()">📤 Экспорт данных</div>
                                  <div onclick="openImportModal()">📥 Импорт расписания</div>
                                  <div onclick="window.location.href='export_schedule_template.php'">📄 Скачать шаблон</div>
                              </div>
                            </div>
                            <button class="secondary-button" onclick="openScheduleManagementModal()">⚙️ Управление</button>
                            <button class="secondary-button" onclick="showShipmentReport()">📄Список Отправлений</button>
                        ` : "" }
                    </div>
                </div>
                <div class="filter-section" id="calendarFilters">
                    <div class="filter-group">
                        <label for="warehouseFilter">Склады:</label>
                        <select id="warehouseFilter" onchange="onWarehouseChange(this.value)">
                            <option value="">Все склады</option>
                        </select>
                    </div>
                    <div class="filter-actions">
                        <button class="apply-button" onclick="applyFilters()">ПРИМЕНИТЬ</button>
                        <button class="reset-button" onclick="resetFilters()">Сбросить</button>
                    </div>
                </div>
                <div class="calendar-view" id="calendarView">
                    <div class="schedule-nav">
                        <button class="nav-button" onclick="changeMonth(-1)">❮</button>
                        <span id="currentMonthYear" style="font-weight:bold;font-size:16px;"></span>
                        <button class="nav-button" onclick="changeMonth(1)">❯</button>
                    </div>
                    <div class="calendar-header">
                        <div>Пн</div><div>Вт</div><div>Ср</div><div>Чт</div><div>Пт</div><div>Сб</div><div>Вс</div>
                    </div>
                    <div class="calendar-grid" id="calendarGrid"></div>
                </div>
            </div>
            ` : "" }
        </div>
    `;
    dynamicContent.innerHTML = html;

    initializeFilters();

    const toggleArchiveBtn = document.getElementById('toggleArchiveBtn');
    if (toggleArchiveBtn) {
        if (userRole === 'client') {
            toggleArchiveBtn.style.display = 'none';
        } else {
            toggleArchiveBtn.addEventListener('click', () => {
                const nextValue = !state.archiveView;
                setArchiveView(nextValue);
                toggleArchiveBtn.textContent = nextValue ? 'Актив' : 'Архив';
                fetchAndDisplayUpcoming(nextValue);
            });
        }
    }

    if (canViewCalendar) {
        renderStaticCalendar();
        fetchDataAndUpdateCalendar();
    }

    fetchAndDisplayUpcoming();
}









// Функция для обновления склада назначения по выбранному городу





// Открытие/закрытие выпадающего меню Excel
function toggleExcelMenu() {
    const menu = document.getElementById("excelMenu");
    const arrow = document.getElementById("excelArrow");
    const btn = document.getElementById("excelDropdownBtn");

    if (!menu || !arrow || !btn) {
        console.warn('Элементы выпадающего меню Excel не найдены.');
        return;
    }

    const opened = menu.classList.toggle("show");
    arrow.innerHTML = opened ? "▲" : "▼";
    btn.classList.toggle("open", opened);
}



function onWarehouseChange(value) {
    state.activeWarehouseFilter = value || '';
    syncWindowFilters();
}

function switchTab(tabName) {
    const tabs = ['upcoming'];
    if (document.getElementById('tab-calendar')) {
        tabs.push('calendar');
    }

    tabs.forEach(tab => {
        const content = document.getElementById(`tabContent-${tab}`);
        const button = document.getElementById(`tab-${tab}`);
        if (content) {
            content.style.display = tab === tabName ? 'block' : 'none';
        }
        if (button) {
            button.classList.toggle('active', tab === tabName);
        }
    });

    if (tabName === 'calendar' && document.getElementById('tab-calendar')) {
        renderStaticCalendar();
        fetchDataAndUpdateCalendar();
    }
}

function showCreateForm() {
    if (!state.canCreateSchedule) {
        alert('Нет прав!');
        return;
    }

    const modalContainer = document.getElementById('modalContainer');
    if (!modalContainer) {
        console.warn('modalContainer не найден в DOM');
        return;
    }

    const timeSlots = Array.from({ length: 24 }, (_, i) =>
        `${String(i).padStart(2, '0')}:00-${String((i + 1) % 24).padStart(2, '0')}:00`
    );

    Promise.all([
        fetch('warehouses.php').then(r => {
            if (!r.ok) {
                throw new Error('Не удалось загрузить список складов');
            }
            return r.json();
        }),
        fetch('cities.php', { cache: 'no-store' }).then(r => {
            if (!r.ok) {
                throw new Error('Не удалось загрузить список городов');
            }
            return r.json();
        })
    ])
    .then(([warehouses, cities]) => {
        const safeWarehouses = Array.isArray(warehouses) ? warehouses : [];
        const safeCities = Array.isArray(cities) ? cities : [];

        const modalContent = document.createElement('div');
        modalContent.className = 'modal-content';
        modalContent.innerHTML = `
            <i class="fas fa-times modal-close" onclick="closeScheduleModal()"></i>
            <div class="modal-header"><h2>Создать отправление</h2></div>
            <div class="modal-body">
                <form id="createScheduleForm">
                    <div class="form-group">
                        <label>Город отправления:</label>
                        <div class="city-select-row">
                            <select name="city" id="citySelect" required>
                                ${safeCities.map(c => `<option value="${c.id}">${c.name}</option>`).join('')}
                            </select>
                            <button type="button" class="icon-button" onclick="addNewCity()">➕</button>
                            <button type="button" class="icon-button" onclick="deleteSelectedCity()">🗑</button>
                        </div>
                    </div>
                    <div class="form-group">
                        <label>Дата выезда:</label>
                        <input type="date" name="accept_date" required>
                    </div>
                    <div class="form-group">
                        <label>Время приёма:</label>
                        <select name="accept_time" required>
                            <option value="08:00-17:00">08:00-17:00</option>
                            <option value="09:00-18:00">09:00-18:00</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Дата сдачи:</label>
                        <input type="date" name="delivery_date" required>
                    </div>
                    <div class="form-group">
                        <label>Склады:</label>
                        <div class="warehouse-checkboxes" id="warehouseCheckboxes">
                            ${safeWarehouses.map(wh => `
                                <div class="warehouse-checkbox-item">
                                    <input type="checkbox" name="warehouses[]" value="${wh.name}" id="warehouse-${wh.name}">
                                    <label for="warehouse-${wh.name}" class="warehouse-label">${wh.name}</label>
                                </div>
                            `).join('')}
                        </div>
                        <div class="warehouse-actions">
                            <button type="button" onclick="addNewWarehouseAndRefresh()">➕ Добавить</button>
                            <button type="button" onclick="enterWarehouseEditMode()">✏️ Редактировать</button>
                            <button type="button" onclick="confirmWarehouseDelete()">🗑️ Удалить</button>
                        </div>
                        <div id="warehouseEditControls" class="warehouse-edit-controls">
                            <button type="button" onclick="saveWarehouseEdits()">💾 Сохранить изменения</button>
                            <button type="button" onclick="cancelWarehouseEdits()">✖️ Отмена</button>
                        </div>
                    </div>
                    <div class="form-group">
                        <label>Маркетплейс:</label>
                        <select name="marketplace" id="marketplaceSelect" required>
                            <option value="Wildberries">Wildberries</option>
                            <option value="Ozon">Ozon</option>
                            <option value="YandexMarket">Яндекс Маркет</option>
                        </select>
                    </div>
                    <div class="form-group" id="timeslotField">
                        <label>Тайм-слот (для Ozon):</label>
                        <select name="timeslot">
                            ${timeSlots.map(slot => `<option value="${slot}">${slot}</option>`).join('')}
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Номер автомобиля:</label>
                        <input type="text" name="car_number">
                    </div>
                    <div class="form-group">
                        <label>ФИО водителя:</label>
                        <input type="text" name="driver_name">
                    </div>
                    <div class="form-group">
                        <label>Номер телефона водителя:</label>
                        <input type="text" name="driver_phone">
                    </div>
                    <div class="form-group">
                        <label>Марка машины:</label>
                        <input type="text" name="car_brand">
                    </div>
                    <div class="form-group">
                        <label>Окончание приёмки (accept_deadline):</label>
                        <input type="datetime-local" name="accept_deadline" required>
                    </div>
                    <div class="modal-actions">
                        <button type="submit" class="action-button save-btn">Сохранить</button>
                    </div>
                    <div class="error-message" id="createError" style="display:none;color:red;"></div>
                </form>
            </div>
        `;

        modalContainer.innerHTML = '';
        modalContainer.appendChild(modalContent);
        modalContainer.style.display = 'block';
        setCurrentModal(modalContainer);

        const form = document.getElementById('createScheduleForm');
        const marketplaceSelect = document.getElementById('marketplaceSelect');
        const timeslotField = document.getElementById('timeslotField');

        if (marketplaceSelect && timeslotField) {
            marketplaceSelect.addEventListener('change', () => {
                timeslotField.style.display = marketplaceSelect.value === 'Ozon' ? 'block' : 'none';
            });
        }

        if (form) {
            form.addEventListener('submit', event => {
                event.preventDefault();
                const formData = new FormData(form);
                const selectedWarehouses = Array.from(form.querySelectorAll('input[name="warehouses[]"]:checked'))
                    .map(cb => cb.value);

                if (selectedWarehouses.length === 0) {
                    const err = document.getElementById('createError');
                    if (err) {
                        err.textContent = 'Выберите хотя бы один склад.';
                        err.style.display = 'block';
                    }
                    return;
                }

                selectedWarehouses.forEach((w, idx) => {
                    formData.append(`warehouses[${idx}]`, w);
                });
                formData.append('action', 'create');

                fetch('schedule.php', { method: 'POST', body: formData })
                    .then(r => r.json())
                    .then(d => {
                        if (d.status === 'success') {
                            fetchScheduleData();
                            fetchDataAndUpdateCalendar();
                            closeScheduleModal();
                        } else {
                            const err = document.getElementById('createError');
                            if (err) {
                                err.textContent = d.message || 'Ошибка сохранения.';
                                err.style.display = 'block';
                            }
                        }
                    })
                    .catch(err => {
                        console.error('Ошибка createScheduleForm:', err);
                        const errBox = document.getElementById('createError');
                        if (errBox) {
                            errBox.textContent = 'Ошибка связи с сервером.';
                            errBox.style.display = 'block';
                        }
                    });
            });
        }

        window.addNewCity = function () {
            const name = prompt('Введите название города:');
            if (!name || !name.trim()) {
                return;
            }
            fetch('cities.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: 'add', name: name.trim() })
            })
            .then(r => r.json())
            .then(data => {
                if (data.status === 'success') {
                    showCreateForm();
                } else {
                    alert('Ошибка: ' + (data.message || 'не удалось добавить город'));
                }
            })
            .catch(err => console.error('Ошибка addNewCity:', err));
        };

        window.deleteSelectedCity = function () {
            const select = document.getElementById('citySelect');
            if (!select) {
                alert('Элемент выбора города не найден.');
                return;
            }
            const id = parseInt(select.value, 10);
            if (!id) {
                alert('Сначала выберите город для удаления.');
                return;
            }
            if (!confirm('Удалить выбранный город?')) {
                return;
            }
            fetch('cities.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: 'delete', id })
            })
            .then(r => r.json())
            .then(data => {
                if (data.status === 'success') {
                    showCreateForm();
                } else {
                    alert('Ошибка: ' + (data.message || 'не удалось удалить город'));
                }
            })
            .catch(err => console.error('Ошибка deleteSelectedCity:', err));
        };
    })
    .catch(err => {
        console.error('Ошибка загрузки данных для формы создания расписания:', err);
        alert('Не удалось загрузить данные для формы. Попробуйте позже.');
    });
}

function closeScheduleModal() {
    const modalContainer = document.getElementById('modalContainer');
    if (modalContainer) {
        modalContainer.style.display = 'none';
        modalContainer.innerHTML = '';
    }
    setCurrentModal(null);
}

function createOrder(scheduleId, city, warehouse, marketplace) {
    closeScheduleModal();
    if (typeof window.openRequestFormModal === 'function') {
        window.openRequestFormModal({ id: scheduleId, city, warehouses: warehouse, marketplace });
    }
}

function openShipmentsForDate(date) {
    const params = new URLSearchParams();
    params.set('combinedDate', date);
    params.set('archived', state.archiveView ? 1 : 0);
    if (state.activeMarketplaceFilter) {
        params.set('marketplace', state.activeMarketplaceFilter);
    }
    if (state.activeCityFilter) {
        params.set('city', state.activeCityFilter);
    }
    if (state.activeWarehouseFilter) {
        params.set('warehouse', state.activeWarehouseFilter);
    }
    if (state.activeStatusFilter) {
        params.set('status', state.activeStatusFilter);
    }

    fetch(`schedule.php?${params.toString()}`)
        .then(response => {
            if (!response.ok) {
                throw new Error('Ошибка загрузки расписания на дату: ' + response.status);
            }
            return response.text();
        })
        .then(html => {
            const modalContainer = document.getElementById('modalContainer');
            if (!modalContainer) {
                return;
            }
            modalContainer.innerHTML = html;
            modalContainer.style.display = 'block';
            setCurrentModal(modalContainer);

            const rows = modalContainer.querySelectorAll('table tr');
            rows.forEach(row => {
                const idCell = row.cells?.[0];
                if (idCell && idCell.textContent && !Number.isNaN(Number(idCell.textContent))) {
                    idCell.style.cursor = 'pointer';
                    idCell.title = 'Открыть детали отправления';
                    idCell.addEventListener('click', () => {
                        const schedId = idCell.textContent.trim();
                        fetch(`schedule.php?id=${schedId}`)
                            .then(r => r.json())
                            .then(data => {
                                if (data.success && data.schedule) {
                                    openSingleShipmentModal(data.schedule);
                                }
                            })
                            .catch(err => console.error('Ошибка при открытии отправления:', err));
                    });
                }
            });
        })
        .catch(err => {
            console.error('Ошибка openShipmentsForDate:', err);
            alert(err.message || 'Не удалось загрузить данные.');
        });
}

function editSchedule(id) {
    if (!state.canCreateSchedule) {
        alert('Нет прав!');
        return;
    }

    fetch(`schedule.php?id=${id}`)
        .then(r => {
            if (!r.ok) {
                throw new Error('Ошибка загрузки: ' + r.status);
            }
            return r.json();
        })
        .then(data => {
            if (!data.success || !data.schedule) {
                alert('Не найдена запись');
                return;
            }

            const sh = data.schedule;
            const modalContainer = document.getElementById('modalContainer');
            if (!modalContainer) {
                return;
            }

            const timeSlots = Array.from({ length: 24 }, (_, i) =>
                `${String(i).padStart(2, '0')}:00-${String((i + 1) % 24).padStart(2, '0')}:00`
            );

            fetch('warehouses.php')
                .then(r2 => {
                    if (!r2.ok) {
                        throw new Error('Ошибка загрузки складов: ' + r2.status);
                    }
                    return r2.json();
                })
                .then(warehouses => {
                    const safeWarehouses = Array.isArray(warehouses) ? warehouses : [];
                    const selectedWarehouses = sh.warehouses ? sh.warehouses.split(',').map(s => s.trim()) : [];
                    const marketplace = sh.marketplace || 'Wildberries';

                    const modalContent = document.createElement('div');
                    modalContent.className = 'modal-content';
                    modalContent.innerHTML = `
                        <i class="fas fa-times modal-close" onclick="closeScheduleModal()"></i>
                        <div class="modal-header">
                            <h2>Редактировать отправление #${sh.id}</h2>
                        </div>
                        <div class="modal-body">
                            <form id="editScheduleForm">
                                <input type="hidden" name="id" value="${sh.id}">
                                <div class="form-group">
                                    <label>Город:</label>
                                    <select name="city" required>
                                        <option value="Хасавюрт" ${sh.city === 'Хасавюрт' ? 'selected' : ''}>Хасавюрт</option>
                                        <option value="Махачкала" ${sh.city === 'Махачкала' ? 'selected' : ''}>Махачкала</option>
                                    </select>
                                </div>
                                <div class="form-group">
                                    <label>Дата приёма:</label>
                                    <input type="date" name="accept_date" value="${sh.accept_date || ''}" required>
                                </div>
                                <div class="form-group">
                                    <label>Время приёма:</label>
                                    <select name="accept_time" required>
                                        <option value="08:00-17:00" ${sh.accept_time === '08:00-17:00' ? 'selected' : ''}>08:00-17:00</option>
                                        <option value="09:00-18:00" ${sh.accept_time === '09:00-18:00' ? 'selected' : ''}>09:00-18:00</option>
                                    </select>
                                </div>
                                <div class="form-group">
                                    <label>Дата сдачи:</label>
                                    <input type="date" name="delivery_date" value="${sh.delivery_date || ''}" required>
                                </div>
                                <div class="form-group">
                                    <label>Склады:</label>
                                    <div class="warehouse-checkboxes">
                                        ${safeWarehouses.map(wh => {
                                            const checked = selectedWarehouses.includes(wh.name) ? 'checked' : '';
                                            return `
                                                <div class="warehouse-checkbox-item">
                                                    <input type="checkbox" name="warehouses[]" value="${wh.name}" id="warehouse-${wh.name}" ${checked}>
                                                    <label for="warehouse-${wh.name}">${wh.name}</label>
                                                </div>
                                            `;
                                        }).join('')}
                                    </div>
                                    <button type="button" class="add-warehouse-button" onclick="addNewWarehouse('editScheduleForm')">Добавить склад</button>
                                </div>
                                <div class="form-group">
                                    <label>Маркетплейс:</label>
                                    <select name="marketplace" id="marketplaceSelectEdit" required>
                                        <option value="Wildberries" ${marketplace === 'Wildberries' ? 'selected' : ''}>Wildberries</option>
                                        <option value="Ozon" ${marketplace === 'Ozon' ? 'selected' : ''}>Ozon</option>
                                        <option value="YandexMarket" ${marketplace === 'YandexMarket' ? 'selected' : ''}>YandexMarket</option>
                                    </select>
                                </div>
                                <div class="form-group" id="timeslotFieldEdit" style="display:${marketplace === 'Ozon' ? 'block' : 'none'};">
                                    <label>Тайм-слот (для Ozon):</label>
                                    <select name="timeslot">
                                        ${timeSlots.map(slot => `
                                            <option value="${slot}" ${sh.timeslot === slot ? 'selected' : ''}>${slot}</option>
                                        `).join('')}
                                    </select>
                                </div>
                                <div class="form-group">
                                    <label>Статус:</label>
                                    <select name="status">
                                        <option value="Приём заявок" ${sh.status === 'Приём заявок' ? 'selected' : ''}>Приём заявок</option>
                                        <option value="В пути" ${sh.status === 'В пути' ? 'selected' : ''}>В пути</option>
                                        <option value="На складе" ${sh.status === 'На складе' ? 'selected' : ''}>На складе</option>
                                        <option value="Завершено" ${sh.status === 'Завершено' ? 'selected' : ''}>Завершено</option>
                                    </select>
                                </div>
                                <div class="form-group">
                                    <label>Номер автомобиля:</label>
                                    <input type="text" name="car_number" value="${sh.car_number || ''}" required>
                                </div>
                                <div class="form-group">
                                    <label>ФИО водителя:</label>
                                    <input type="text" name="driver_name" value="${sh.driver_name || ''}" required>
                                </div>
                                <div class="form-group">
                                    <label>Номер телефона водителя:</label>
                                    <input type="text" name="driver_phone" value="${sh.driver_phone || ''}" required>
                                </div>
                                <div class="form-group">
                                    <label>Марка машины:</label>
                                    <input type="text" name="car_brand" value="${sh.car_brand || ''}" required>
                                </div>
                                <div class="form-group">
                                    <label>Окончание приёмки (deadline):</label>
                                    <input type="datetime-local" name="accept_deadline" value="${sh.accept_deadline ? sh.accept_deadline.replace(' ', 'T') : ''}">
                                </div>
                                <div class="modal-actions">
                                    <button type="submit" class="action-button save-btn">Сохранить</button>
                                    <button type="button" class="action-button delete-btn" onclick="deleteSchedule(${sh.id})">Удалить</button>
                                </div>
                                <div class="error-message" id="editError" style="display:none;color:red;"></div>
                            </form>
                        </div>
                    `;

                    modalContainer.innerHTML = '';
                    modalContainer.appendChild(modalContent);
                    modalContainer.style.display = 'block';
                    setCurrentModal(modalContainer);

                    const marketSel = document.getElementById('marketplaceSelectEdit');
                    const timeslotField = document.getElementById('timeslotFieldEdit');
                    if (marketSel && timeslotField) {
                        marketSel.addEventListener('change', () => {
                            timeslotField.style.display = marketSel.value === 'Ozon' ? 'block' : 'none';
                        });
                    }

                    const editForm = document.getElementById('editScheduleForm');
                    if (editForm) {
                        editForm.addEventListener('submit', e => {
                            e.preventDefault();
                            const formData = new FormData(editForm);
                            const selectedWh = Array.from(editForm.querySelectorAll('input[name="warehouses[]"]:checked'))
                                .map(cb => cb.value);

                            if (selectedWh.length === 0) {
                                const err = document.getElementById('editError');
                                if (err) {
                                    err.textContent = 'Выберите хотя бы один склад.';
                                    err.style.display = 'block';
                                }
                                return;
                            }

                            selectedWh.forEach((w, idx) => {
                                formData.append(`warehouses[${idx}]`, w);
                            });
                            formData.append('action', 'edit');

                            fetch('schedule.php', { method: 'POST', body: formData })
                                .then(r => r.json())
                                .then(d => {
                                    if (d.status === 'success') {
                                        fetchScheduleData();
                                        fetchDataAndUpdateCalendar();
                                        closeScheduleModal();
                                    } else {
                                        const err = document.getElementById('editError');
                                        if (err) {
                                            err.textContent = d.message || 'Ошибка сохранения.';
                                            err.style.display = 'block';
                                        }
                                    }
                                })
                                .catch(err => {
                                    console.error('Ошибка editScheduleForm:', err);
                                    const errBox = document.getElementById('editError');
                                    if (errBox) {
                                        errBox.textContent = 'Ошибка связи с сервером.';
                                        errBox.style.display = 'block';
                                    }
                                });
                        });
                    }
                })
                .catch(err2 => {
                    console.error('Ошибка warehouses:', err2);
                    alert('Не удалось загрузить список складов.');
                });
        })
        .catch(err => console.error('Ошибка editSchedule:', err));
}

function deleteSchedule(id) {
    if (!confirm('Удалить это расписание?')) {
        return;
    }

    fetch('schedule.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'delete', id })
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            alert(data.message || 'Действие выполнено.');
            fetchScheduleData();
            fetchDataAndUpdateCalendar();
            loadManagementSchedules();
        } else {
            alert('Ошибка: ' + (data.message || 'не удалось удалить расписание'));
        }
    })
    .catch(err => {
        console.error('Ошибка deleteSchedule:', err);
        alert('Ошибка сети: ' + err.message);
    });
}

function archiveSchedule(id) {
    if (!confirm('Отправить расписание в архив?')) {
        return;
    }

    fetch('mass_update_schedule.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'archive', schedule_ids: [id] })
    })
    .then(r => r.json())
    .then(data => {
        if (data.success && data.results && data.results[id] && data.results[id].status === 'archived') {
            alert('Расписание архивировано');
            loadManagementSchedules();
            fetchScheduleData();
            fetchDataAndUpdateCalendar();
        } else {
            const msg = data.results && data.results[id] && data.results[id].message
                ? data.results[id].message
                : 'Ошибка архивации';
            alert(msg);
        }
    })
    .catch(err => {
        console.error('Ошибка archiveSchedule:', err);
        alert('Ошибка сети: ' + err.message);
    });
}

function resetFilters() {
    const warehouseSelect = document.getElementById('warehouseFilter');
    if (warehouseSelect) {
        warehouseSelect.value = '';
    }
    state.activeWarehouseFilter = '';
    syncWindowFilters();
    fetchDataAndUpdateCalendar();
}

function fetchScheduleData() {
    fetchAndDisplayUpcoming(state.archiveView);
}



function applyFilters() {
    const warehouseSelect = document.getElementById('warehouseFilter');
    if (!warehouseSelect) {
        console.warn('Элемент #warehouseFilter не найден при применении фильтров.');
        return;
    }

    const value = warehouseSelect.value || '';
    state.activeWarehouseFilter = value;
    syncWindowFilters();
    fetchDataAndUpdateCalendar();
}



// Закрытие при клике вне меню
document.addEventListener("mousedown", function(e) {
    const menu = document.getElementById("excelMenu");
    const btn = document.getElementById("excelDropdownBtn");
    const arrow = document.getElementById("excelArrow");

    if (!menu || !btn) return;

    if (!menu.contains(e.target) && !btn.contains(e.target)) {
        menu.classList.remove("show");
        btn.classList.remove("open");
        if (arrow) {
            arrow.innerHTML = "▼";
        }
    }
});







function showShipmentReport() {
    const modal = document.getElementById("shipmentReportModal");
    const modalContent = document.getElementById("shipmentReportText");
    if (!modal || !modalContent) {
        return;
    }

    const renderer = window.renderShipmentReportView;
    if (typeof renderer === 'function') {
        renderer(modalContent, {
            defaultIncludeActive: shipmentReportState.includeActive,
            defaultGroupMode: shipmentReportState.groupMode,
            onIncludeActiveChange(value) {
                shipmentReportState.includeActive = value;
            },
            onGroupModeChange(mode) {
                shipmentReportState.groupMode = mode === 'trip' ? 'trip' : 'date';
            }
        });
    } else {
        modalContent.innerHTML = '<p>Модуль списка отправлений недоступен.</p>';
    }

    modal.style.display = "block";
}

function switchShipmentSubTab(index, total) {
    for (let i = 0; i < total; i++) {
        const tabBtn = document.getElementById(`tabBtn${i}`);
        const tabContent = document.getElementById(`shTab${i}`);
        if (tabBtn) {
            tabBtn.classList.toggle('active', i === index);
        }
        if (tabContent) {
            tabContent.style.display = (i === index) ? 'block' : 'none';
        }
    }
}

function renderShipmentDetailsHTML(sh) {
    const role = typeof userRole !== 'undefined' ? userRole : (window.userRole || 'client');
    const localCanEdit = role === "admin" || role === "manager";
    const statusOptions = [
        "Ожидает отправки",
        "В пути",
        "Завершено"
    ].map(s => `<option value="${s}" ${sh.status === s ? 'selected' : ''}>${s}</option>`).join('');
    return `
        <div class="shipment-card">
            <h3>🚚 ${sh.city} → ${sh.warehouses}</h3>
            <p><strong>Дата сдачи:</strong> ${sh.delivery_date || '—'}</p>
            <p><strong>Дата приёмки:</strong> ${sh.accept_date || '—'} ${sh.accept_time || ''}</p>
            <p><strong>Автомобиль:</strong> ${sh.car_brand || '—'} ${sh.car_number || '—'}</p>
            <p><strong>Водитель:</strong> ${sh.driver_name || '—'} (${sh.driver_phone || '—'})</p>
            <p><strong>Маркетплейс:</strong> ${sh.marketplace || '—'}</p>
            <p><strong>Таймслот:</strong> ${sh.timeslot || '—'}</p>
            <p><strong>Статус:</strong> ${sh.status || '—'}</p>
            ${localCanEdit ? `
                <div class="shipment-actions">
                    <label>Изменить статус:</label>
                    <select onchange="updateStatus(${sh.id}, this.value)">
                        ${statusOptions}
                    </select>
                    <button onclick="editSchedule(${sh.id})">✏️ Редактировать</button>
                    <button onclick="deleteSchedule(${sh.id})">🗑️ Удалить</button>
                </div>
            ` : ''}
        </div>
    `;
}

registerWarehouseCallbacks({ showCreateForm });
registerManagementCallbacks({ fetchScheduleData });

const scheduleGlobalBindings = {
    loadSchedule,
    switchTab,
    showCreateForm,
    toggleExcelMenu,
    exportSchedule,
    openImportModal,
    openScheduleManagementModal,
    closeScheduleManagementModal,
    showShipmentReport,
    changeMonth,
    onWarehouseChange,
    applyFilters,
    resetFilters,
    openShipmentsForDate,
    closeScheduleModal,
    openSingleShipmentModal,
    createOrder,
    editSchedule,
    deleteSchedule,
    archiveSchedule,
    addNewWarehouseAndRefresh,
    enterWarehouseEditMode,
    confirmWarehouseDelete,
    saveWarehouseEdits,
    cancelWarehouseEdits,
    addNewWarehouse,
    massManageSchedules,
    updateStatus,
    fetchAndDisplayUpcoming,
    showImportResultModal,
    loadManagementSchedules,
    filterByCity,
    updateDestinationWarehouses
};

Object.assign(window, scheduleGlobalBindings);

export {
    loadSchedule,
    switchTab,
    showCreateForm,
    toggleExcelMenu,
    exportSchedule,
    openImportModal,
    openScheduleManagementModal,
    closeScheduleManagementModal,
    showShipmentReport,
    changeMonth,
    onWarehouseChange,
    applyFilters,
    resetFilters,
    openShipmentsForDate,
    closeScheduleModal,
    openSingleShipmentModal,
    createOrder,
    editSchedule,
    deleteSchedule,
    archiveSchedule,
    addNewWarehouseAndRefresh,
    enterWarehouseEditMode,
    confirmWarehouseDelete,
    saveWarehouseEdits,
    cancelWarehouseEdits,
    addNewWarehouse,
    massManageSchedules,
    updateStatus,
    fetchAndDisplayUpcoming,
    showImportResultModal,
    loadManagementSchedules,
    filterByCity,
    updateDestinationWarehouses
};
