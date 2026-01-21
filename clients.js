// clients.js — модуль администрирования пользователей
(function () {
    'use strict';

    const STATE = {
        page: 1,
        perPage: 20,
        search: '',
        role: '',
        status: '',
        verified: '',
        sortKey: 'last_login',
        sortDirection: 'desc',
        loading: false,
        users: [],
        pagination: {
            page: 1,
            per_page: 20,
            total: 0,
            total_pages: 1
        },
        meta: {
            roles: [],
            statuses: [],
            supportsStatus: false,
            supportsVerification: false,
            supportsLastLogin: false,
            allowedSorts: []
        },
        error: null,
        notification: null
    };

    const IDS = {
        root: 'adminUsersRoot',
        notification: 'adminUsersNotification',
        search: 'adminUsersSearch',
        role: 'adminUsersRoleFilter',
        status: 'adminUsersStatusFilter',
        verified: 'adminUsersVerifiedFilter',
        perPage: 'adminUsersPerPage',
        tableBody: 'adminUsersTableBody',
        table: 'adminUsersTable',
        pagination: 'adminUsersPagination',
        summary: 'adminUsersSummary'
    };

    const ROLE_LABELS = {
        admin: 'Администратор',
        manager: 'Менеджер',
        accountant: 'Бухгалтер',
        client: 'Клиент',
        deliverer: 'Доставщик',
        driver: 'Водитель',
        receiver: 'Приёмщик'
    };

    let searchTimer = null;
    let notificationTimer = null;
    let activeModal = null;

    function escapeHtml(text) {
        if (text === null || text === undefined) {
            return '';
        }
        return String(text)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function formatRole(role) {
        if (role === null || role === undefined) {
            return '—';
        }
        const normalized = String(role);
        if (normalized.trim() === '') {
            return '—';
        }
        return ROLE_LABELS[normalized] || normalized;
    }
    function ensureLayout() {
        const container = document.getElementById('dynamicContent');
        if (!container) {
            console.error('Контейнер dynamicContent не найден.');
            return null;
        }

        let root = document.getElementById(IDS.root);
        if (!root) {
            container.innerHTML = `
                <section class="admin-users" id="${IDS.root}">
                    <div class="admin-users__header">
                        <div>
                            <h2 class="admin-users__title">Управление пользователями</h2>
                            <p class="admin-users__subtitle">Просмотр, обновление контактов, изменение ролей и отправка сброса пароля.</p>
                        </div>
                        <div class="admin-users__header-actions">
                            <button type="button" class="admin-users__button admin-users__button--secondary" data-admin-users-refresh>
                                <i class="fas fa-rotate"></i>
                                <span>Обновить</span>
                            </button>
                        </div>
                    </div>
                    <div id="${IDS.notification}" class="admin-users__notification" role="status" aria-live="polite" hidden></div>
                    <div class="admin-users__filters" id="adminUsersFilters">
                        <label class="admin-users__filter">
                            <span>Поиск</span>
                            <input type="search" id="${IDS.search}" placeholder="Имя, email или телефон" autocomplete="off">
                        </label>
                        <label class="admin-users__filter">
                            <span>Роль</span>
                            <select id="${IDS.role}">
                                <option value="">Все роли</option>
                            </select>
                        </label>
                        <label class="admin-users__filter" id="adminUsersStatusFilterWrapper">
                            <span>Статус</span>
                            <select id="${IDS.status}">
                                <option value="">Все статусы</option>
                            </select>
                        </label>
                        <label class="admin-users__filter" id="adminUsersVerifiedFilterWrapper">
                            <span>Верификация</span>
                            <select id="${IDS.verified}">
                                <option value="">Все</option>
                                <option value="1">Подтверждён</option>
                                <option value="0">Не подтверждён</option>
                            </select>
                        </label>
                        <label class="admin-users__filter admin-users__filter--compact">
                            <span>На странице</span>
                            <select id="${IDS.perPage}">
                                <option value="10">10</option>
                                <option value="20" selected>20</option>
                                <option value="50">50</option>
                                <option value="100">100</option>
                            </select>
                        </label>
                    </div>
                    <div class="admin-users__summary" id="${IDS.summary}">Загрузка…</div>
                    <div class="admin-users__table-wrapper">
                        <table class="admin-users__table" id="${IDS.table}" aria-describedby="${IDS.summary}">
                            <thead>
                                <tr>
                                    <th scope="col" data-sort-key="id">ID</th>
                                    <th scope="col" data-sort-key="first_name">Имя</th>
                                    <th scope="col">Email</th>
                                    <th scope="col">Телефон</th>
                                    <th scope="col" data-sort-key="role">Роль</th>
                                    <th scope="col" data-sort-key="status">Статус</th>
                                    <th scope="col" data-sort-key="is_verified">Верификация</th>
                                    <th scope="col" data-sort-key="last_login">Последний вход</th>
                                    <th scope="col" class="admin-users__actions-header">Действия</th>
                                </tr>
                            </thead>
                            <tbody id="${IDS.tableBody}"></tbody>
                        </table>
                    </div>
                    <div class="admin-users__pagination" id="${IDS.pagination}" aria-label="Навигация по страницам"></div>
                </section>
            `;
            root = document.getElementById(IDS.root);
            attachEventListeners(root);
        }

        return root;
    }
    function attachEventListeners(root) {
        const refreshBtn = root.querySelector('[data-admin-users-refresh]');
        if (refreshBtn) {
            refreshBtn.addEventListener('click', () => {
                fetchUsersAndRender();
            });
        }

        const searchInput = document.getElementById(IDS.search);
        if (searchInput) {
            searchInput.addEventListener('input', (event) => {
                const value = event.target.value.trim();
                window.clearTimeout(searchTimer);
                searchTimer = window.setTimeout(() => {
                    if (STATE.search === value) {
                        return;
                    }
                    STATE.search = value;
                    STATE.page = 1;
                    fetchUsersAndRender();
                }, 300);
            });
        }

        const roleSelect = document.getElementById(IDS.role);
        if (roleSelect) {
            roleSelect.addEventListener('change', (event) => {
                STATE.role = event.target.value;
                STATE.page = 1;
                fetchUsersAndRender();
            });
        }

        const statusSelect = document.getElementById(IDS.status);
        if (statusSelect) {
            statusSelect.addEventListener('change', (event) => {
                STATE.status = event.target.value;
                STATE.page = 1;
                fetchUsersAndRender();
            });
        }

        const verifiedSelect = document.getElementById(IDS.verified);
        if (verifiedSelect) {
            verifiedSelect.addEventListener('change', (event) => {
                STATE.verified = event.target.value;
                STATE.page = 1;
                fetchUsersAndRender();
            });
        }

        const perPageSelect = document.getElementById(IDS.perPage);
        if (perPageSelect) {
            perPageSelect.addEventListener('change', (event) => {
                const value = Number.parseInt(event.target.value, 10);
                if (Number.isNaN(value) || value <= 0) {
                    return;
                }
                STATE.perPage = value;
                STATE.page = 1;
                fetchUsersAndRender();
            });
        }

        const table = document.getElementById(IDS.table);
        if (table) {
            table.addEventListener('click', (event) => {
                const actionButton = event.target.closest('[data-admin-action]');
                if (actionButton) {
                    event.preventDefault();
                    const userId = Number.parseInt(actionButton.dataset.userId, 10);
                    const action = actionButton.dataset.adminAction;
                    if (!Number.isInteger(userId)) {
                        return;
                    }
                    const user = STATE.users.find((item) => Number.parseInt(item.id, 10) === userId);
                    if (!user) {
                        showNotification('error', 'Не удалось найти данные пользователя. Обновите таблицу.');
                        return;
                    }
                    handleAction(action, user, actionButton);
                    return;
                }

                const sortTarget = event.target.closest('th[data-sort-key]');
                if (!sortTarget) {
                    return;
                }
                const sortKey = sortTarget.dataset.sortKey;
                if (!sortKey || !STATE.meta.allowedSorts.includes(sortKey)) {
                    return;
                }
                if (STATE.sortKey === sortKey) {
                    STATE.sortDirection = STATE.sortDirection === 'asc' ? 'desc' : 'asc';
                } else {
                    STATE.sortKey = sortKey;
                    STATE.sortDirection = 'asc';
                }
                STATE.page = 1;
                fetchUsersAndRender();
            });
        }

        const pagination = document.getElementById(IDS.pagination);
        if (pagination) {
            pagination.addEventListener('click', (event) => {
                const pageButton = event.target.closest('[data-page]');
                if (!pageButton) {
                    return;
                }
                const nextPage = Number.parseInt(pageButton.dataset.page, 10);
                if (!Number.isInteger(nextPage) || nextPage === STATE.page) {
                    return;
                }
                STATE.page = Math.max(1, nextPage);
                fetchUsersAndRender({ keepScroll: true });
            });
        }
    }
    function handleAction(action, user, triggerEl) {
        switch (action) {
            case 'edit-profile':
                openProfileModal(user);
                break;
            case 'change-role':
                openRoleModal(user);
                break;
            case 'send-reset':
                openPasswordResetConfirmation(user);
                break;
            case 'verify-user':
                submitUserVerification(user.id, { trigger: triggerEl });
                break;
            default:
                console.warn('Неизвестное действие администратора:', action);
        }
    }

    function setLoading(isLoading) {
        STATE.loading = isLoading;
        const root = document.getElementById(IDS.root);
        if (root) {
            root.classList.toggle('admin-users--loading', Boolean(isLoading));
        }
    }

    function render() {
        renderNotification();
        renderFilters();
        renderSummary();
        renderTable();
        renderPagination();
        renderSortState();
    }

    function renderNotification() {
        const notificationEl = document.getElementById(IDS.notification);
        if (!notificationEl) {
            return;
        }
        if (!STATE.notification) {
            notificationEl.hidden = true;
            notificationEl.textContent = '';
            notificationEl.classList.remove('admin-users__notification--error', 'admin-users__notification--success');
            return;
        }
        const { type, message } = STATE.notification;
        notificationEl.textContent = message;
        notificationEl.hidden = false;
        notificationEl.classList.toggle('admin-users__notification--success', type === 'success');
        notificationEl.classList.toggle('admin-users__notification--error', type === 'error');
    }

    function showNotification(type, message) {
        STATE.notification = { type, message };
        renderNotification();
        window.clearTimeout(notificationTimer);
        notificationTimer = window.setTimeout(() => {
            STATE.notification = null;
            renderNotification();
        }, 6000);
    }
    function renderFilters() {
        const roleSelect = document.getElementById(IDS.role);
        if (roleSelect) {
            const selectedRole = STATE.role;
            let optionsHtml = '<option value="">Все роли</option>';
            STATE.meta.roles.forEach((role) => {
                const safeValue = escapeHtml(role ?? '');
                const roleLabel = escapeHtml(formatRole(role));
                optionsHtml += `<option value="${safeValue}"${role === selectedRole ? ' selected' : ''}>${roleLabel}</option>`;
            });
            roleSelect.innerHTML = optionsHtml;
            roleSelect.value = selectedRole;
        }

        const statusWrapper = document.getElementById('adminUsersStatusFilterWrapper');
        const statusSelect = document.getElementById(IDS.status);
        if (statusWrapper && statusSelect) {
            statusWrapper.hidden = !STATE.meta.supportsStatus;
            const selectedStatus = STATE.status;
            let statusOptions = '<option value="">Все статусы</option>';
            STATE.meta.statuses.forEach((status) => {
                const safeStatus = escapeHtml(status);
                statusOptions += `<option value="${safeStatus}"${status === selectedStatus ? ' selected' : ''}>${safeStatus || '—'}</option>`;
            });
            statusSelect.innerHTML = statusOptions;
            statusSelect.value = selectedStatus;
        }

        const verifiedWrapper = document.getElementById('adminUsersVerifiedFilterWrapper');
        if (verifiedWrapper) {
            verifiedWrapper.hidden = !STATE.meta.supportsVerification;
        }

        const perPageSelect = document.getElementById(IDS.perPage);
        if (perPageSelect) {
            perPageSelect.value = String(STATE.perPage);
        }

        const searchInput = document.getElementById(IDS.search);
        if (searchInput && searchInput.value.trim() !== STATE.search) {
            searchInput.value = STATE.search;
        }
    }

    function renderSummary() {
        const summary = document.getElementById(IDS.summary);
        if (!summary) {
            return;
        }
        if (STATE.loading) {
            summary.textContent = 'Загрузка данных…';
            return;
        }
        const total = STATE.pagination.total || 0;
        const page = STATE.pagination.page || STATE.page;
        const totalPages = STATE.pagination.total_pages || 1;
        summary.textContent = `Найдено ${total} пользовател${getPlural(total, 'ь', 'я', 'ей')}. Страница ${page} из ${totalPages}.`;
    }

    function renderTable() {
        const tbody = document.getElementById(IDS.tableBody);
        if (!tbody) {
            return;
        }

        if (STATE.loading) {
            tbody.innerHTML = '<tr><td colspan="9" class="admin-users__table-empty">Загрузка пользователей…</td></tr>';
            return;
        }

        if (STATE.error) {
            tbody.innerHTML = `<tr><td colspan="9" class="admin-users__table-empty">${escapeHtml(STATE.error)}</td></tr>`;
            return;
        }

        if (!Array.isArray(STATE.users) || STATE.users.length === 0) {
            tbody.innerHTML = '<tr><td colspan="9" class="admin-users__table-empty">Пользователи не найдены по выбранным параметрам.</td></tr>';
            return;
        }

        const rows = STATE.users.map((user) => buildTableRow(user)).join('');
        tbody.innerHTML = rows;
    }

    function renderPagination() {
        const pagination = document.getElementById(IDS.pagination);
        if (!pagination) {
            return;
        }

        const totalPages = Number.parseInt(STATE.pagination.total_pages, 10) || 1;
        const currentPage = Number.parseInt(STATE.pagination.page, 10) || STATE.page;

        if (totalPages <= 1) {
            pagination.innerHTML = '';
            pagination.classList.add('admin-users__pagination--hidden');
            return;
        }

        pagination.classList.remove('admin-users__pagination--hidden');
        const pageItems = buildPaginationItems(totalPages, currentPage);
        pagination.innerHTML = pageItems.map((item) => {
            if (item === 'ellipsis') {
                return '<span class="admin-users__pagination-ellipsis">…</span>';
            }
            const { page, label, active } = item;
            return `<button type="button" class="admin-users__pagination-btn${active ? ' is-active' : ''}" data-page="${page}">${label}</button>`;
        }).join('');
    }

    function renderSortState() {
        const table = document.getElementById(IDS.table);
        if (!table) {
            return;
        }
        const headers = table.querySelectorAll('thead th[data-sort-key]');
        headers.forEach((th) => {
            const key = th.dataset.sortKey;
            const isActive = key === STATE.sortKey;
            th.classList.toggle('is-sorted', isActive);
            th.dataset.sortIndicator = isActive ? (STATE.sortDirection === 'asc' ? '▲' : '▼') : '';
        });
    }
    function getPlural(value, form1, form2, form5) {
        const absValue = Math.abs(Number.parseInt(value, 10));
        const lastTwo = absValue % 100;
        if (lastTwo >= 11 && lastTwo <= 19) {
            return form5;
        }
        const last = absValue % 10;
        if (last === 1) {
            return form1;
        }
        if (last >= 2 && last <= 4) {
            return form2;
        }
        return form5;
    }

    function buildTableRow(user) {
        const id = escapeHtml(user.id ?? '');
        const firstName = escapeHtml(user.first_name ?? '');
        const lastName = escapeHtml(user.last_name ?? '');
        const fullName = `${firstName}${firstName && lastName ? ' ' : ''}${lastName}` || '—';
        const email = escapeHtml(user.email ?? '');
        const phone = escapeHtml(user.phone ?? '');
        const role = escapeHtml(formatRole(user.role));
        const statusBadge = renderStatusBadge(user);
        const verified = Number.parseInt(user.is_verified ?? 0, 10) === 1 ? '<span class="admin-users__verified admin-users__verified--yes">Да</span>' : '<span class="admin-users__verified admin-users__verified--no">Нет</span>';
        const lastLogin = formatLastLogin(user.last_login, STATE.meta.supportsLastLogin);

        return `
            <tr>
                <td data-label="ID">${id}</td>
                <td data-label="Имя">${fullName}</td>
                <td data-label="Email">${email || '—'}</td>
                <td data-label="Телефон">${phone || '—'}</td>
                <td data-label="Роль"><span class="admin-users__role">${role || '—'}</span></td>
                <td data-label="Статус">${statusBadge}</td>
                <td data-label="Верификация">${verified}</td>
                <td data-label="Последний вход">${lastLogin}</td>
                <td data-label="Действия" class="admin-users__actions">
                    <button type="button" class="admin-users__button admin-users__button--ghost" data-admin-action="edit-profile" data-user-id="${id}">
                        <i class="fas fa-user-pen"></i>
                        <span>Контакты</span>
                    </button>
                    <button type="button" class="admin-users__button admin-users__button--ghost" data-admin-action="change-role" data-user-id="${id}">
                        <i class="fas fa-user-shield"></i>
                        <span>Роль</span>
                    </button>
                    <button type="button" class="admin-users__button admin-users__button--ghost" data-admin-action="send-reset" data-user-id="${id}">
                        <i class="fas fa-key"></i>
                        <span>Сброс пароля</span>
                    </button>
                </td>
            </tr>
        `;
    }

    function renderStatusBadge(user) {
        const statusRaw = user.status;
        const verified = Number.parseInt(user.is_verified ?? 0, 10) === 1;
        const numericId = Number.parseInt(user.id, 10);
        const hasValidId = Number.isInteger(numericId) && numericId > 0;
        const safeId = hasValidId ? escapeHtml(String(user.id)) : '';

        let badgeHtml;
        if (statusRaw === undefined || statusRaw === null || String(statusRaw).trim() === '') {
            badgeHtml = `<span class="admin-users__status-badge ${verified ? 'admin-users__status-badge--success' : 'admin-users__status-badge--warning'}">${verified ? 'Подтверждён' : 'Ожидает подтверждения'}</span>`;
        } else {
            const statusText = String(statusRaw).trim();
            const lowered = statusText.toLowerCase();
            let modifier = 'info';
            if (['active', 'активен', 'активный', 'enabled'].includes(lowered)) {
                modifier = 'success';
            } else if (['blocked', 'заблокирован', 'ban', 'inactive', 'disabled', 'deactivated'].includes(lowered)) {
                modifier = 'danger';
            } else if (['pending', 'ожидает', 'на проверке'].includes(lowered)) {
                modifier = 'warning';
            }
            badgeHtml = `<span class="admin-users__status-badge admin-users__status-badge--${modifier}">${escapeHtml(statusText)}</span>`;
        }

        if (!verified && hasValidId) {
            const labelSuffix = safeId ? ` пользователя #${safeId}` : '';
            const verifyButton = `<button type="button" class="admin-users__verify-button" data-admin-action="verify-user" data-user-id="${safeId}" aria-label="Подтвердить${labelSuffix}">Подтвердить</button>`;
            return `<div class="admin-users__status-wrapper">${badgeHtml}${verifyButton}</div>`;
        }

        return badgeHtml;
    }

    function formatLastLogin(value, isSupported) {
        if (!isSupported) {
            return '—';
        }
        if (!value) {
            return '—';
        }
        const raw = typeof value === 'string' ? value.replace(' ', 'T') : value;
        const date = new Date(raw);
        if (Number.isNaN(date.getTime())) {
            return escapeHtml(String(value));
        }
        return date.toLocaleString('ru-RU', { year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit' });
    }

    function buildPaginationItems(totalPages, currentPage) {
        const items = [];
        const maxVisible = 7;
        if (totalPages <= maxVisible) {
            for (let page = 1; page <= totalPages; page += 1) {
                items.push({ page, label: page, active: page === currentPage });
            }
            return items;
        }

        items.push({ page: Math.max(1, currentPage - 1), label: '‹', active: false });

        const visible = new Set([1, totalPages, currentPage]);
        visible.add(currentPage - 1);
        visible.add(currentPage + 1);
        visible.add(2);
        visible.add(totalPages - 1);

        const sorted = Array.from(visible)
            .filter((page) => page >= 1 && page <= totalPages)
            .sort((a, b) => a - b);

        let prev = 0;
        sorted.forEach((page) => {
            if (page - prev > 1) {
                items.push('ellipsis');
            }
            items.push({ page, label: page, active: page === currentPage });
            prev = page;
        });

        items.push({ page: Math.min(totalPages, currentPage + 1), label: '›', active: false });
        return items;
    }
    async function requestUsers() {
        const params = new URLSearchParams();
        params.set('page', String(Math.max(1, STATE.page)));
        params.set('per_page', String(Math.max(1, STATE.perPage)));
        if (STATE.search) {
            params.set('search', STATE.search);
        }
        if (STATE.role) {
            params.set('role', STATE.role);
        }
        if (STATE.status && STATE.meta.supportsStatus) {
            params.set('status', STATE.status);
        }
        if (STATE.verified && STATE.meta.supportsVerification) {
            params.set('verified', STATE.verified);
        }
        if (STATE.sortKey) {
            params.set('sort', STATE.sortKey);
            params.set('direction', STATE.sortDirection === 'asc' ? 'ASC' : 'DESC');
        }

        const response = await fetch(`get_users.php?${params.toString()}`, { credentials: 'include' });
        if (!response.ok) {
            throw new Error(`Ошибка сервера (${response.status})`);
        }
        const payload = await response.json();
        if (!payload || payload.success !== true) {
            throw new Error(payload && payload.message ? payload.message : 'Не удалось получить список пользователей.');
        }
        return payload;
    }

    async function fetchUsersAndRender(options = {}) {
        const root = ensureLayout();
        if (!root) {
            return;
        }

        STATE.error = null;
        setLoading(true);
        render();

        try {
            const data = await requestUsers();
            STATE.users = Array.isArray(data.users) ? data.users : [];
            if (data.pagination) {
                STATE.pagination = {
                    page: Number.parseInt(data.pagination.page, 10) || STATE.page,
                    per_page: Number.parseInt(data.pagination.per_page, 10) || STATE.perPage,
                    total: Number.parseInt(data.pagination.total, 10) || 0,
                    total_pages: Number.parseInt(data.pagination.total_pages, 10) || 1
                };
                STATE.page = STATE.pagination.page;
                STATE.perPage = STATE.pagination.per_page;
            } else {
                STATE.pagination = { page: STATE.page, per_page: STATE.perPage, total: STATE.users.length, total_pages: 1 };
            }

            if (data.meta) {
                STATE.meta.roles = Array.isArray(data.meta.roles) ? data.meta.roles : [];
                STATE.meta.statuses = Array.isArray(data.meta.statuses) ? data.meta.statuses : [];
                STATE.meta.supportsStatus = Boolean(data.meta.supports_status);
                STATE.meta.supportsVerification = Boolean(data.meta.supports_verification);
                STATE.meta.supportsLastLogin = Boolean(data.meta.supports_last_login);
                STATE.meta.allowedSorts = Array.isArray(data.meta.allowed_sort) ? data.meta.allowed_sort : [];
            }

            if (data.sort) {
                if (typeof data.sort.key === 'string') {
                    STATE.sortKey = data.sort.key;
                }
                if (typeof data.sort.direction === 'string') {
                    STATE.sortDirection = data.sort.direction.toLowerCase() === 'asc' ? 'asc' : 'desc';
                }
            }

            render();

            if (options.keepScroll !== true) {
                root.scrollIntoView({ block: 'start', behavior: 'smooth' });
            }
        } catch (error) {
            STATE.error = error.message || 'Неизвестная ошибка загрузки пользователей.';
            render();
            showNotification('error', STATE.error);
        } finally {
            setLoading(false);
            render();
        }
    }
    function closeModal() {
        if (activeModal && activeModal.parentElement) {
            activeModal.parentElement.removeChild(activeModal);
        }
        activeModal = null;
    }

    function openModal({ title, content, submitText = 'Сохранить', cancelText = 'Отмена', onSubmit, focusSelector }) {
        closeModal();
        const overlay = document.createElement('div');
        overlay.className = 'admin-users__modal-overlay';

        const dialog = document.createElement('div');
        dialog.className = 'admin-users__modal';
        overlay.appendChild(dialog);

        const form = document.createElement('form');
        form.className = 'admin-users__modal-form';
        form.innerHTML = `
            <div class="admin-users__modal-header">
                <h3 class="admin-users__modal-title">${escapeHtml(title)}</h3>
                <button type="button" class="admin-users__modal-close" aria-label="Закрыть" data-modal-close>
                    <i class="fas fa-xmark"></i>
                </button>
            </div>
            <div class="admin-users__modal-body">${content}</div>
            <div class="admin-users__modal-error" data-modal-error hidden></div>
            <div class="admin-users__modal-footer">
                <button type="button" class="admin-users__button admin-users__button--ghost" data-modal-cancel>${escapeHtml(cancelText)}</button>
                <button type="submit" class="admin-users__button" data-modal-submit>${escapeHtml(submitText)}</button>
            </div>
        `;

        dialog.appendChild(form);
        document.body.appendChild(overlay);
        activeModal = overlay;

        const closeBtn = form.querySelector('[data-modal-close]');
        const cancelBtn = form.querySelector('[data-modal-cancel]');
        const submitBtn = form.querySelector('[data-modal-submit]');
        const errorBox = form.querySelector('[data-modal-error]');

        const resetError = () => {
            if (errorBox) {
                errorBox.hidden = true;
                errorBox.textContent = '';
            }
        };

        const setBusy = (busy) => {
            form.classList.toggle('is-busy', busy);
            if (submitBtn) {
                submitBtn.disabled = busy;
            }
            if (cancelBtn) {
                cancelBtn.disabled = busy;
            }
        };

        const showError = (message) => {
            if (errorBox) {
                errorBox.textContent = message;
                errorBox.hidden = false;
            }
        };

        const modalApi = {
            close: closeModal,
            setBusy,
            setError: showError
        };

        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            if (typeof onSubmit !== 'function') {
                closeModal();
                return;
            }
            resetError();
            setBusy(true);
            try {
                await onSubmit(new FormData(form), modalApi);
            } catch (error) {
                showError(error && error.message ? error.message : 'Произошла ошибка.');
            } finally {
                setBusy(false);
            }
        });

        const closeHandler = (event) => {
            event.preventDefault();
            closeModal();
        };

        if (closeBtn) {
            closeBtn.addEventListener('click', closeHandler);
        }
        if (cancelBtn) {
            cancelBtn.addEventListener('click', closeHandler);
        }
        overlay.addEventListener('click', (event) => {
            if (event.target === overlay) {
                closeModal();
            }
        });

        setTimeout(() => {
            let focusTarget = focusSelector ? form.querySelector(focusSelector) : form.querySelector('input, select, textarea');
            if (focusTarget) {
                focusTarget.focus();
            }
        }, 50);
    }
    function openProfileModal(user) {
        const content = `
            <div class="admin-users__form-grid">
                <label class="admin-users__form-field">
                    <span>Имя</span>
                    <input type="text" name="first_name" value="${escapeHtml(user.first_name ?? '')}" maxlength="120">
                </label>
                <label class="admin-users__form-field">
                    <span>Фамилия</span>
                    <input type="text" name="last_name" value="${escapeHtml(user.last_name ?? '')}" maxlength="120">
                </label>
                <label class="admin-users__form-field">
                    <span>Отчество</span>
                    <input type="text" name="middle_name" value="${escapeHtml(user.middle_name ?? '')}" maxlength="120">
                </label>
                <label class="admin-users__form-field">
                    <span>Email</span>
                    <input type="email" name="email" value="${escapeHtml(user.email ?? '')}" maxlength="190" autocomplete="off">
                </label>
                <label class="admin-users__form-field">
                    <span>Телефон</span>
                    <input type="tel" name="phone" value="${escapeHtml(user.phone ?? '')}" maxlength="32" autocomplete="off">
                </label>
                <label class="admin-users__form-field">
                    <span>Компания</span>
                    <input type="text" name="company_name" value="${escapeHtml(user.company_name ?? '')}" maxlength="190">
                </label>
                <label class="admin-users__form-field">
                    <span>Магазин</span>
                    <input type="text" name="store_name" value="${escapeHtml(user.store_name ?? '')}" maxlength="190">
                </label>
                ${STATE.meta.supportsStatus ? `
                    <label class="admin-users__form-field">
                        <span>Статус</span>
                        <input type="text" name="status" value="${escapeHtml(user.status ?? '')}" maxlength="120">
                    </label>
                ` : ''}
            </div>
        `;

        openModal({
            title: `Контакты пользователя #${escapeHtml(user.id)}`,
            content,
            submitText: 'Сохранить',
            onSubmit: async (formData, modalApi) => {
                const payload = Object.fromEntries(formData.entries());
                payload.user_id = user.id;
                await submitProfileUpdate(payload, modalApi);
            },
            focusSelector: 'input[name="first_name"]'
        });
    }

    function openRoleModal(user) {
        const rolesOptions = STATE.meta.roles.length ? STATE.meta.roles : ['admin', 'manager', 'accountant', 'client', 'deliverer', 'driver', 'receiver'];
        const optionsHtml = rolesOptions.map((role) => {
            const safeValue = escapeHtml(role ?? '');
            const label = escapeHtml(formatRole(role));
            const selected = role === user.role ? ' selected' : '';
            return `<option value="${safeValue}"${selected}>${label}</option>`;
        }).join('');

        const content = `
            <p class="admin-users__modal-description">Выберите новую роль для пользователя <strong>${escapeHtml(user.first_name ?? '')} ${escapeHtml(user.last_name ?? '')}</strong>.</p>
            <label class="admin-users__form-field">
                <span>Роль</span>
                <select name="role">
                    ${optionsHtml}
                </select>
            </label>
        `;

        openModal({
            title: `Изменение роли #${escapeHtml(user.id)}`,
            content,
            submitText: 'Обновить роль',
            onSubmit: async (formData, modalApi) => {
                const newRole = formData.get('role');
                await submitRoleChange(user.id, newRole, modalApi);
            },
            focusSelector: 'select[name="role"]'
        });
    }

    function openPasswordResetConfirmation(user) {
        const content = `
            <p class="admin-users__modal-description">
                Отправить письмо со сбросом пароля на адрес <strong>${escapeHtml(user.email || '—')}</strong>?<br>
                Пользователь получит код, действительный 15 минут.
            </p>
        `;

        openModal({
            title: `Сброс пароля #${escapeHtml(user.id)}`,
            content,
            submitText: 'Отправить письмо',
            onSubmit: async (_formData, modalApi) => {
                await submitPasswordReset(user.id, modalApi);
            }
        });
    }
    async function submitUserVerification(userId, { modalApi = null, trigger } = {}) {
        // Улучшенная проверка и преобразование user_id
        let numericId = null;
        
        if (typeof userId === 'number') {
            numericId = Math.floor(userId);
        } else if (typeof userId === 'string') {
            numericId = Number.parseInt(userId.trim(), 10);
        } else if (userId != null) {
            numericId = Number.parseInt(String(userId), 10);
        }
        
        if (!Number.isInteger(numericId) || numericId <= 0 || isNaN(numericId)) {
            console.error('submitUserVerification: Invalid userId:', userId, 'type:', typeof userId, 'parsed:', numericId);
            const message = 'Некорректный идентификатор пользователя.';
            if (modalApi) {
                throw new Error(message);
            }
            showNotification('error', message);
            return;
        }

        const isElement = typeof HTMLElement !== 'undefined' && trigger instanceof HTMLElement;
        const button = isElement ? trigger : null;
        if (button) {
            button.disabled = true;
            button.classList.add('is-busy');
        }

        try {
            const response = await fetch('admin_verify_user.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                credentials: 'include',
                body: JSON.stringify({ user_id: numericId })
            });
            const data = await response.json().catch(() => null);
            if (!response.ok || !data || data.success !== true) {
                const message = data && data.message ? data.message : `Не удалось подтвердить пользователя (код ${response.status}).`;
                throw new Error(message);
            }

            if (modalApi && typeof modalApi.close === 'function') {
                modalApi.close();
            } else {
                closeModal();
            }

            showNotification('success', data.message || 'Пользователь успешно подтверждён.');
            await fetchUsersAndRender({ keepScroll: true });
        } catch (error) {
            const message = error && error.message ? error.message : 'Не удалось подтвердить пользователя.';
            if (modalApi) {
                throw new Error(message);
            }
            showNotification('error', message);
        } finally {
            if (button) {
                button.disabled = false;
                button.classList.remove('is-busy');
            }
        }
    }

    async function submitProfileUpdate(payload, modalApi) {
        const response = await fetch('update_user_profile.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            credentials: 'include',
            body: JSON.stringify(payload)
        });
        const data = await response.json().catch(() => null);
        if (!response.ok || !data || data.success !== true) {
            const message = data && data.message ? data.message : `Не удалось обновить данные пользователя (код ${response.status}).`;
            throw new Error(message);
        }
        modalApi.close();
        showNotification('success', data.message || 'Профиль пользователя обновлён.');
        await fetchUsersAndRender({ keepScroll: true });
    }

    async function submitRoleChange(userId, role, modalApi) {
        const response = await fetch('update_user_role.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            credentials: 'include',
            body: JSON.stringify({ user_id: userId, role })
        });
        const data = await response.json().catch(() => null);
        if (!response.ok || !data || data.success !== true) {
            const message = data && data.message ? data.message : `Не удалось изменить роль (код ${response.status}).`;
            throw new Error(message);
        }
        modalApi.close();
        showNotification('success', data.message || 'Роль пользователя обновлена.');
        await fetchUsersAndRender({ keepScroll: true });
    }

    async function submitPasswordReset(userId, modalApi) {
        const response = await fetch('admin_send_password_reset.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            credentials: 'include',
            body: JSON.stringify({ user_id: userId })
        });
        const data = await response.json().catch(() => null);
        if (!response.ok || !data || data.success !== true) {
            const message = data && data.message ? data.message : `Не удалось отправить письмо (код ${response.status}).`;
            throw new Error(message);
        }
        modalApi.close();
        showNotification('success', data.message || 'Инструкция по сбросу пароля отправлена.');
    }
    function loadAdminUsers() {
        STATE.page = 1;
        fetchUsersAndRender();
    }

    window.AdminUsersModule = {
        load: loadAdminUsers,
        reload: fetchUsersAndRender
    };

    window.loadAdminUsers = loadAdminUsers;
})();
