(function (global) {
    'use strict';

    const API_ENDPOINTS = {
        list: 'api/improvements_list.php',
        complete: 'api/improvements_update_status.php',
        remove: 'api/improvements_delete.php',
    };

    const STATUS_LABELS = {
        new: 'Новая',
        done: 'Выполнена',
    };

    const state = {
        items: [],
        filter: ['new', 'done'],
        columnFilters: {
            new: { query: '', selectorOnly: false, screenshotOnly: false },
            done: { query: '', selectorOnly: false, screenshotOnly: false },
        },
    };

    let highlightedElement = null;
    let highlightTimer = null;

    function $(selector) {
        return document.querySelector(selector);
    }

    function createStatusBadge(status) {
        const span = document.createElement('span');
        span.className = `improvements-card__status improvements-status-${status}`;
        span.textContent = STATUS_LABELS[status] || status;
        return span;
    }

    function formatDate(value) {
        if (!value) return '—';
        const date = new Date(value);
        if (Number.isNaN(date.getTime())) return value;
        return date.toLocaleString('ru-RU');
    }

    function renderEmpty(container, text) {
        container.innerHTML = `<div class="improvements-empty">${text}</div>`;
    }

    function renderCards(items = state.items) {
        state.items = Array.isArray(items) ? items : [];
        const lists = {
            new: $('#improvementsListNew'),
            done: $('#improvementsListDone'),
        };
        const statsBlocks = {
            new: $('#improvementsStatsNew'),
            done: $('#improvementsStatsDone'),
        };
        const badges = {
            new: $('#improvementsBadgeNew'),
            done: $('#improvementsBadgeDone'),
        };

        const hasLists = Object.values(lists).every(Boolean);
        if (!hasLists) return;

        const updateStats = (status, totalItems, filteredItems) => {
            const block = statsBlocks[status];
            const badge = badges[status];
            if (badge) {
                badge.textContent = filteredItems.length;
            }
            if (!block) return;
            const withSelector = totalItems.filter((item) => Boolean(item.element_selector)).length;
            const withScreenshot = totalItems.filter((item) => Boolean(item.screenshot_path)).length;
            block.innerHTML = `
                <div><strong>Всего:</strong> ${totalItems.length}</div>
                <div><strong>Отфильтровано:</strong> ${filteredItems.length}</div>
                <div><strong>С селектором:</strong> ${withSelector}</div>
                <div><strong>Со скрином:</strong> ${withScreenshot}</div>
            `;
        };

        const createCard = (item) => {
            const card = document.createElement('article');
            card.className = 'improvements-card';
            card.dataset.id = item.id;

            const header = document.createElement('div');
            header.className = 'improvements-card__header';

            const title = document.createElement('h3');
            title.className = 'improvements-card__title';
            title.textContent = item.title || 'Без названия';
            header.appendChild(title);
            header.appendChild(createStatusBadge(item.status));

            const meta = document.createElement('div');
            meta.className = 'improvements-card__meta';
            meta.innerHTML = `
                <span>Создана: ${formatDate(item.created_at)}</span>
                <span>Контакт: ${item.contact || '—'}</span>
                ${item.active_section ? `<span>Раздел: ${item.active_section}</span>` : ''}
                ${item.active_tab ? `<span>Вкладка: ${item.active_tab}</span>` : ''}
                ${item.current_url ? `<span>URL: ${item.current_url}</span>` : ''}
            `;

            const tags = document.createElement('div');
            tags.className = 'improvements-card__actions';

            const selectorTag = document.createElement('span');
            selectorTag.className = 'improvements-tag';
            selectorTag.textContent = `Селектор: ${item.element_selector || '—'}`;

            const screenshotTag = document.createElement('span');
            screenshotTag.className = 'improvements-tag';
            screenshotTag.textContent = `Скрин: ${item.screenshot_path ? 'есть' : 'нет'}`;

            tags.appendChild(selectorTag);
            tags.appendChild(screenshotTag);

            const details = document.createElement('div');
            details.className = 'improvements-card__details';
            details.innerHTML = `
                <span class="improvements-card__details-title">Детали</span>
                <div>${item.details || item.description || '—'}</div>
            `;

            const actions = document.createElement('div');
            actions.className = 'improvements-card__actions';

            const openBtn = document.createElement('button');
            openBtn.type = 'button';
            openBtn.className = 'improvements-btn improvements-btn--light';
            openBtn.textContent = 'Открыть карточку';
            openBtn.dataset.action = 'open';
            openBtn.dataset.id = item.id;

            const doneBtn = document.createElement('button');
            doneBtn.type = 'button';
            doneBtn.className = 'improvements-btn';
            doneBtn.textContent = 'Выполнено';
            doneBtn.dataset.action = 'complete';
            doneBtn.dataset.id = item.id;
            doneBtn.disabled = item.status === 'done';

            const deleteBtn = document.createElement('button');
            deleteBtn.type = 'button';
            deleteBtn.className = 'improvements-btn improvements-btn--ghost';
            deleteBtn.textContent = 'Удалить';
            deleteBtn.dataset.action = 'delete';
            deleteBtn.dataset.id = item.id;

            const viewElementBtn = document.createElement('button');
            viewElementBtn.type = 'button';
            viewElementBtn.className = 'improvements-btn improvements-btn--ghost';
            viewElementBtn.textContent = 'Показать элемент';
            viewElementBtn.dataset.action = 'view-element';
            viewElementBtn.dataset.selector = item.element_selector || '';
            viewElementBtn.disabled = !item.element_selector;

            const viewScreenshotBtn = document.createElement('button');
            viewScreenshotBtn.type = 'button';
            viewScreenshotBtn.className = 'improvements-btn improvements-btn--ghost';
            viewScreenshotBtn.textContent = 'Скриншот';
            viewScreenshotBtn.dataset.action = 'view-screenshot';
            viewScreenshotBtn.dataset.screenshot = item.screenshot_path || '';
            viewScreenshotBtn.disabled = !item.screenshot_path;

            actions.appendChild(openBtn);
            actions.appendChild(doneBtn);
            actions.appendChild(deleteBtn);
            actions.appendChild(viewElementBtn);
            actions.appendChild(viewScreenshotBtn);

            card.appendChild(header);
            card.appendChild(meta);
            card.appendChild(tags);
            card.appendChild(details);
            card.appendChild(actions);

            return card;
        };

        const applyFilters = (status) => {
            const settings = state.columnFilters[status];
            const baseItems = state.items.filter((item) => item.status === status);
            const query = (settings.query || '').trim().toLowerCase();
            const filtered = baseItems.filter((item) => {
                if (settings.selectorOnly && !item.element_selector) return false;
                if (settings.screenshotOnly && !item.screenshot_path) return false;
                if (!query) return true;
                const haystack = [
                    item.title,
                    item.details,
                    item.description,
                    item.contact,
                    item.current_url,
                    item.active_section,
                    item.active_tab,
                ]
                    .filter(Boolean)
                    .join(' ')
                    .toLowerCase();
                return haystack.includes(query);
            });
            return { baseItems, filtered };
        };

        ['new', 'done'].forEach((status) => {
            const list = lists[status];
            if (!list) return;
            const { baseItems, filtered } = applyFilters(status);
            updateStats(status, baseItems, filtered);
            if (filtered.length === 0) {
                renderEmpty(list, 'Нет карточек под текущий фильтр.');
                return;
            }
            const fragment = document.createDocumentFragment();
            filtered.forEach((item) => fragment.appendChild(createCard(item)));
            list.innerHTML = '';
            list.appendChild(fragment);
        });
    }

    async function fetchImprovements() {
        const params = new URLSearchParams();
        params.set('status', state.filter.join(','));

        const response = await fetch(`${API_ENDPOINTS.list}?${params.toString()}`, { credentials: 'include' });
        if (!response.ok) {
            throw new Error(`Ошибка загрузки списка: ${response.status}`);
        }

        const data = await response.json();
        if (!data.success) {
            throw new Error(data.message || 'Не удалось получить заявки');
        }

        state.items = Array.isArray(data.items) ? data.items : [];
        return state.items;
    }

    async function markDone(id) {
        const body = {
            id,
            status: 'done',
            resolution_comment: '',
        };

        const response = await fetch(API_ENDPOINTS.complete, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            credentials: 'include',
            body: JSON.stringify(body),
        });

        const data = await response.json();
        if (!response.ok || !data.success) {
            const message = data.message || 'Не удалось обновить статус.';
            throw new Error(message);
        }
    }

    async function deleteItem(id) {
        const response = await fetch(API_ENDPOINTS.remove, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            credentials: 'include',
            body: JSON.stringify({ id }),
        });
        const data = await response.json();
        if (!response.ok || !data.success) {
            const message = data.message || 'Не удалось удалить заявку.';
            throw new Error(message);
        }
    }

    function openCard(id) {
        const modal = $('#improvementCardModal');
        const meta = $('#improvementCardMeta');
        const desc = $('#improvementCardDescription');
        const selector = $('#improvementCardSelector');
        const screenshot = $('#improvementCardScreenshot');
        const viewElementBtn = $('#improvementCardViewElement');
        const viewScreenshotBtn = $('#improvementCardViewScreenshot');
        const doneBtn = $('#improvementCardDone');
        const delBtn = $('#improvementCardDelete');

        const item = state.items.find((entry) => Number(entry.id) === Number(id));
        if (!modal || !item || !meta || !desc || !doneBtn || !delBtn || !selector || !screenshot || !viewElementBtn || !viewScreenshotBtn) return;

        meta.innerHTML = `
            <div>Статус: ${STATUS_LABELS[item.status] || item.status}</div>
            <div>Создана: ${formatDate(item.created_at)}</div>
            <div>Контакт: ${item.contact || '—'}</div>
            <div>Раздел: ${item.active_section || '—'}</div>
            <div>Вкладка: ${item.active_tab || '—'}</div>
            <div>URL: ${item.current_url || '—'}</div>
            <div>Решение: ${item.resolution_comment || '—'}</div>
        `;
        desc.textContent = item.details || item.description || 'Описание отсутствует.';

        selector.textContent = item.element_selector || 'Селектор недоступен';
        screenshot.textContent = item.screenshot_path || 'Скриншот отсутствует';

        viewElementBtn.dataset.selector = item.element_selector || '';
        viewElementBtn.disabled = !item.element_selector;

        viewScreenshotBtn.dataset.screenshot = item.screenshot_path || '';
        viewScreenshotBtn.disabled = !item.screenshot_path;

        doneBtn.dataset.id = item.id;
        doneBtn.disabled = item.status === 'done';
        delBtn.dataset.id = item.id;

        modal.style.display = 'flex';
    }

    function closeCard() {
        const modal = $('#improvementCardModal');
        if (modal) {
            modal.style.display = 'none';
        }
    }

    function highlightElement(selector) {
        if (!selector) {
            alert('Селектор не указан.');
            return;
        }

        const target = document.querySelector(selector);
        if (!target) {
            alert('Элемент по селектору не найден.');
            return;
        }

        if (highlightedElement) {
            highlightedElement.classList.remove('improvements-highlight');
        }
        if (highlightTimer) {
            clearTimeout(highlightTimer);
        }

        highlightedElement = target;
        target.classList.add('improvements-highlight');
        target.scrollIntoView({ behavior: 'smooth', block: 'center' });

        highlightTimer = setTimeout(() => {
            target.classList.remove('improvements-highlight');
            highlightedElement = null;
        }, 3000);
    }

    function openScreenshot(path) {
        if (!path) {
            alert('Скриншот недоступен.');
            return;
        }
        window.open(path, '_blank', 'noopener');
    }

    async function handleAction(action, id) {
        try {
            if (action === 'view-element') {
                highlightElement(id);
                return;
            }

            if (action === 'view-screenshot') {
                openScreenshot(id);
                return;
            }

            if (action === 'open') {
                openCard(id);
                return;
            }

            if (action === 'complete') {
                await markDone(id);
            }

            if (action === 'delete') {
                if (!confirm('Удалить заявку?')) {
                    return;
                }
                await deleteItem(id);
            }

            await refresh();
        } catch (error) {
            alert(error.message || 'Произошла ошибка.');
            console.error('Ошибка обработки действия по заявкам:', error);
        }
    }

    function bindEvents() {
        const columns = $('#improvementsColumns');
        const refreshBtn = $('#improvementsRefresh');
        const showAllBtn = $('#improvementsShowAll');
        const modal = $('#improvementCardModal');
        const closeBtn = $('#improvementCardClose');
        const modalDone = $('#improvementCardDone');
        const modalDelete = $('#improvementCardDelete');
        const modalViewElement = $('#improvementCardViewElement');
        const modalViewScreenshot = $('#improvementCardViewScreenshot');

        const applyFilterChange = (status, key, value) => {
            if (!state.columnFilters[status]) return;
            state.columnFilters[status][key] = value;
            renderCards();
        };

        const filterControls = {
            new: {
                query: $('#improvementsFilterQueryNew'),
                selector: $('#improvementsFilterSelectorNew'),
                screenshot: $('#improvementsFilterScreenshotNew'),
            },
            done: {
                query: $('#improvementsFilterQueryDone'),
                selector: $('#improvementsFilterSelectorDone'),
                screenshot: $('#improvementsFilterScreenshotDone'),
            },
        };

        Object.entries(filterControls).forEach(([status, controls]) => {
            if (controls.query) {
                controls.query.addEventListener('input', (event) => {
                    applyFilterChange(status, 'query', event.target.value);
                });
            }
            if (controls.selector) {
                controls.selector.addEventListener('change', (event) => {
                    applyFilterChange(status, 'selectorOnly', Boolean(event.target.checked));
                });
            }
            if (controls.screenshot) {
                controls.screenshot.addEventListener('change', (event) => {
                    applyFilterChange(status, 'screenshotOnly', Boolean(event.target.checked));
                });
            }
        });

        if (columns) {
            columns.addEventListener('click', (event) => {
                const target = event.target.closest('[data-action]');
                if (!target) return;
                const action = target.dataset.action;
                let payload = null;
                if (action === 'view-element') {
                    payload = target.dataset.selector || '';
                } else if (action === 'view-screenshot') {
                    payload = target.dataset.screenshot || '';
                } else {
                    payload = Number(target.dataset.id);
                }
                if (!payload) return;
                handleAction(action, payload);
            });
        }

        if (refreshBtn) {
            refreshBtn.addEventListener('click', () => refresh());
        }

        if (showAllBtn) {
            showAllBtn.addEventListener('click', () => {
                state.filter = ['new', 'done'];
                refresh();
            });
        }

        if (modal && closeBtn) {
            closeBtn.addEventListener('click', closeCard);
            modal.addEventListener('click', (event) => {
                if (event.target === modal) {
                    closeCard();
                }
            });
        }

        if (modalDone) {
            modalDone.addEventListener('click', async (event) => {
                const id = Number(event.target.dataset.id);
                if (!id) return;
                await handleAction('complete', id);
                closeCard();
            });
        }

        if (modalDelete) {
            modalDelete.addEventListener('click', async (event) => {
                const id = Number(event.target.dataset.id);
                if (!id) return;
                await handleAction('delete', id);
                closeCard();
            });
        }

        if (modalViewElement) {
            modalViewElement.addEventListener('click', (event) => {
                const selector = event.target.dataset.selector || '';
                if (!selector) return;
                highlightElement(selector);
            });
        }

        if (modalViewScreenshot) {
            modalViewScreenshot.addEventListener('click', (event) => {
                const path = event.target.dataset.screenshot || '';
                if (!path) return;
                openScreenshot(path);
            });
        }
    }

    async function refresh() {
        const lists = [
            $('#improvementsListNew'),
            $('#improvementsListDone'),
        ];
        lists.forEach((node) => {
            if (node) {
                node.innerHTML = '<div class="improvements-empty">Загрузка заявок…</div>';
            }
        });
        try {
            const items = await fetchImprovements();
            renderCards(items);
        } catch (error) {
            console.error(error);
            lists.forEach((node) => {
                if (node) {
                    renderEmpty(node, error.message || 'Не удалось получить список.');
                }
            });
        }
    }

    function initialize() {
        bindEvents();
        refresh();
    }

    global.initializeImprovements = initialize;
})(window);
