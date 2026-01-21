function prepareQrDataUrl(qrCode) {
    return new Promise((resolve, reject) => {
        if (!window?.QRCode) {
            reject(new Error('QRCode library is not available'));
            return;
        }

        const offscreenContainer = document.createElement('div');
        offscreenContainer.style.position = 'absolute';
        offscreenContainer.style.left = '-9999px';
        offscreenContainer.style.top = '0';
        offscreenContainer.style.width = '220px';
        offscreenContainer.style.height = '220px';
        offscreenContainer.style.opacity = '0';
        offscreenContainer.style.pointerEvents = 'none';

        document.body.appendChild(offscreenContainer);

        let settled = false;
        const resolveOnce = (value) => {
            if (settled) {
                return;
            }
            settled = true;
            if (offscreenContainer.parentNode) {
                offscreenContainer.parentNode.removeChild(offscreenContainer);
            }
            resolve(value);
        };

        const rejectOnce = (error) => {
            if (settled) {
                return;
            }
            settled = true;
            if (offscreenContainer.parentNode) {
                offscreenContainer.parentNode.removeChild(offscreenContainer);
            }
            reject(error);
        };

        const handleWithCanvas = (canvas) => {
            try {
                resolveOnce(canvas.toDataURL('image/png'));
            } catch (error) {
                rejectOnce(error);
            }
        };

        const handleWithImage = (img) => {
            const finalize = () => {
                resolveOnce(img.src);
            };

            const handleError = () => {
                rejectOnce(new Error('Не удалось загрузить изображение QR-кода'));
            };

            if (img.complete && img.naturalWidth !== 0) {
                finalize();
                return;
            }

            img.addEventListener('load', finalize, { once: true });
            img.addEventListener('error', handleError, { once: true });
        };

        const waitForElement = () => {
            if (settled) {
                return;
            }

            const qrElement = offscreenContainer.querySelector('canvas, img');
            if (!qrElement) {
                const scheduleNext = typeof window.requestAnimationFrame === 'function'
                    ? window.requestAnimationFrame.bind(window)
                    : (callback) => setTimeout(callback, 16);
                scheduleNext(waitForElement);
                return;
            }

            if (qrElement.tagName.toLowerCase() === 'canvas') {
                handleWithCanvas(qrElement);
            } else {
                handleWithImage(qrElement);
            }
        };

        try {
            new QRCode(offscreenContainer, {
                text: qrCode,
                width: 220,
                height: 220,
                colorDark: '#0f172a',
                colorLight: '#ffffff'
            });
        } catch (error) {
            rejectOnce(error);
            return;
        }

        waitForElement();
    });
}

const SUPPORT_PHONE_NUMBER = '+79227048304';
const SUPPORT_PHONE_HREF = 'tel:+79227048304';

// Управление заказами
class OrdersManager {
    constructor() {
        this.orders = [];
        this.filteredOrders = [];
        this.currentTab = 'active';
        this.init();
    }

    init() {
        this.setupTabs();
        const btn = document.getElementById('createOrderBtn');
        btn?.addEventListener('click', () => {
            this.navigateToScheduleSection();
        });
        this.loadOrders();
    }

    navigateToScheduleSection() {
        if (typeof window.app?.switchSection === 'function') {
            window.app.switchSection('schedule');
        }

        const scheduleSection = document.getElementById('scheduleSection');
        scheduleSection?.scrollIntoView({ behavior: 'smooth', block: 'start' });

        const updateActiveState = (elements) => {
            elements.forEach(element => {
                const section = element.dataset.section;
                if (!section) {
                    return;
                }

                element.classList.toggle('active', section === 'schedule');
            });
        };

        updateActiveState(document.querySelectorAll('.nav-link'));
        updateActiveState(document.querySelectorAll('.mobile-nav-item'));
    }

    setupTabs() {
        const tabBtns = document.querySelectorAll('#ordersSection .tab-btn');
        tabBtns.forEach(btn => {
            btn.addEventListener('click', () => {
                const tab = btn.dataset.tab;
                this.switchTab(tab);
                
                tabBtns.forEach(b => b.classList.remove('active'));
                btn.classList.add('active');
            });
        });
    }

    switchTab(tab) {
        this.currentTab = tab;
        this.filterOrders();
        this.renderOrders();
    }

    async loadOrders() {
        try {
            const response = await fetch('../get_orders.php', { credentials: 'include' });
            const data = await response.json();
            this.orders = data.orders || [];
            this.filterOrders();
            this.renderOrders();
        } catch (error) {
            window.app.showError('Не удалось загрузить заказы');
        }
    }

    filterOrders() {
        this.filteredOrders = this.orders.filter(order => {
            if (this.currentTab === 'active') {
                return !['Доставлен', 'Отменен', 'Возвращен'].includes(order.status);
            } else if (this.currentTab === 'archive') {
                return ['Доставлен', 'Отменен', 'Возвращен'].includes(order.status);
            }
            return true;
        });
    }

    canDeleteOrder(order) {
        if (!order) return false;

        const allowedStatuses = ['Выгрузите товар'];
        const status = (order.status || '').trim();

        return allowedStatuses.includes(status);
    }

    getOrderMarketplaces(order) {
        const marketplaces = [];
        if (!order) {
            return marketplaces;
        }

        const knownMarketplaceTitles = {
            wildberries: 'Wildberries',
            ozon: 'Ozon'
        };

        const pushUnique = (value) => {
            if (value === null || value === undefined) {
                return;
            }

            const raw = typeof value === 'string' ? value.trim() : String(value).trim();
            if (!raw || raw.toLowerCase() === 'null') {
                return;
            }

            const normalizedKey = raw.toLowerCase();
            const displayValue = knownMarketplaceTitles[normalizedKey] || raw;

            if (!marketplaces.some(existing => existing.toLowerCase() === displayValue.toLowerCase())) {
                marketplaces.push(displayValue);
            }
        };

        const processRawMarketplace = (rawValue) => {
            if (Array.isArray(rawValue)) {
                rawValue.forEach(processRawMarketplace);
                return;
            }

            if (rawValue === null || rawValue === undefined) {
                return;
            }

            if (typeof rawValue === 'string') {
                const trimmed = rawValue.trim();
                if (!trimmed) {
                    return;
                }

                if (trimmed.startsWith('[') && trimmed.endsWith(']')) {
                    try {
                        const parsed = JSON.parse(trimmed);
                        processRawMarketplace(parsed);
                        return;
                    } catch (error) {
                        // Не удалось распарсить список маркетплейсов как JSON
                    }
                }

                trimmed.split(/[\n,;]+/).forEach(part => pushUnique(part));
                return;
            }

            pushUnique(rawValue);
        };

        const scheduleMarketplaceRaw = order.schedule?.marketplace ?? order.schedule_marketplace ?? null;
        processRawMarketplace(scheduleMarketplaceRaw);

        if (!marketplaces.length) {
            if (order.marketplace_wildberries) {
                pushUnique('Wildberries');
            }
            if (order.marketplace_ozon) {
                pushUnique('Ozon');
            }
        }

        return marketplaces;
    }

    renderOrders() {
        const grid = document.getElementById('ordersGrid');
        if (!grid) return;

        if (this.filteredOrders.length === 0) {
            grid.innerHTML = `
                <div class="empty-state">
                    <i class="fas fa-box-open"></i>
                    <h3>Нет заказов</h3>
                    <p>${this.currentTab === 'active' ? 'У вас нет активных заказов' : 'Архив заказов пуст'}</p>
                </div>
            `;
            return;
        }

        grid.innerHTML = this.filteredOrders.map(order => {
            const statusClass = this.getStatusClass(order.status);
            const marketplaces = this.getOrderMarketplaces(order);
            const marketplacesDisplay = marketplaces.length ? marketplaces.join(', ') : '—';
            const paymentRow = this.renderPaymentRow(order);
            const routeId = order.route?.id ?? order.route_id ?? order.schedule?.route_id ?? null;
            const routeLabel = order.route?.warehouse_label || '';
            const routeCity = order.schedule?.city || '—';
            const routeWarehouse = order.schedule?.warehouses || '—';
            const routeDirection = `${routeCity} → ${routeWarehouse}`;
            const departureRaw = order.route?.departure_date ?? order.schedule?.accept_date ?? order.schedule?.delivery_date ?? null;
            const deliveryRaw = order.schedule?.delivery_date ?? order.route?.departure_date ?? order.schedule?.accept_date ?? null;
            const departureDateLabel = window.utils.formatShortDate(departureRaw);
            const deliveryDateLabel = window.utils.formatShortDate(deliveryRaw);
            const packagingType = order.reception?.packaging_type ?? order.packaging_type;
            const packagingSummary = window.utils.formatPackagingSummary(packagingType, order.reception?.boxes);
            const costValue = window.utils.formatCurrency(order.reception?.payment ?? 0);
            const packagingCostLine = `${packagingSummary} · ${costValue}`;
            const detailsButton = `
                <button type="button" class="action-btn order-details-btn" data-order-id="${order.order_id}">
                    <i class="fas fa-info-circle"></i>
                    Детали заказа
                </button>
            `;

            const cardActions = this.renderOrderActions(order).join('');
            const headerButtons = `
                <div class="order-header-buttons">
                    ${cardActions}
                    ${detailsButton}
                </div>
            `;

            return `
                <div class="order-card" data-id="${order.order_id}">
                    <div class="order-header">
                        <div class="order-id">Заказ #${order.order_id}</div>
                        <div class="order-header-actions">
                            <div class="order-status ${statusClass}">${order.status}</div>
                            ${headerButtons}
                        </div>
                    </div>

                    <div class="order-info">
                        <div class="order-info-row order-info-dates">
                            <span class="order-info-label">Выезд:</span>
                            <span class="order-info-value">${departureDateLabel}</span>
                            <span class="order-info-separator">/</span>
                            <span class="order-info-label">Сдача:</span>
                            <span class="order-info-value">${deliveryDateLabel}</span>
                        </div>
                        <div class="order-info-row order-info-packaging">
                            <span class="order-info-value">${packagingCostLine}</span>
                        </div>
                        <div class="order-info-row order-info-direction">
                            <span class="order-info-label">Направление:</span>
                            <span class="order-info-value">${routeDirection}</span>
                        </div>
                        <div class="order-info-row order-info-marketplaces">
                            <span class="order-info-label">Маркетплейсы:</span>
                            <span class="order-info-value">${marketplacesDisplay}</span>
                        </div>
                        ${paymentRow}
                    </div>
                </div>
            `;
        }).join('');

        // Добавляем обработчики кликов
        grid.querySelectorAll('.order-card').forEach(card => {
            card.addEventListener('click', (e) => {
                if (!e.target.closest('.action-btn') && !e.target.closest('.pay-order-btn')) {
                    const orderId = parseInt(card.dataset.id);
                    this.showOrderDetails(orderId);
                }
            });

            const detailsBtn = card.querySelector('.order-details-btn');
            detailsBtn?.addEventListener('click', (event) => {
                event.stopPropagation();
                const orderId = parseInt(detailsBtn.dataset.orderId || card.dataset.id, 10);
                this.showOrderDetails(orderId);
            });

            // Обработчик для кнопок оплаты
            card.querySelectorAll('.pay-order-btn')?.forEach(btn => {
                btn.addEventListener('click', (event) => {
                    event.stopPropagation();
                    const orderId = parseInt(btn.dataset.orderId, 10);
                    this.openPaymentModal(orderId);
                });
            });
        });

        // Добавляем стили
        if (!document.getElementById('emptyStateStyles')) {
            const styles = document.createElement('style');
            styles.id = 'emptyStateStyles';
            styles.textContent = `
                .empty-state {
                    text-align: center;
                    padding: 60px 20px;
                    color: var(--text-secondary);
                }
                .empty-state i {
                    font-size: 3rem;
                    margin-bottom: 16px;
                    color: var(--text-light);
                }
                .empty-state h3 {
                    font-size: 1.3rem;
                    margin-bottom: 8px;
                    color: var(--text-primary);
                }
                .empty-state p {
                    font-size: 1rem;
                }
                .order-info-payment {
                    display: flex;
                    align-items: center;
                    gap: 12px;
                    flex-wrap: wrap;
                }
                .order-info-payment .order-info-value {
                    display: flex;
                    align-items: center;
                    gap: 12px;
                    flex-wrap: wrap;
                }
                .order-info-payment .pay-status-paid {
                    color: #16a34a;
                    font-weight: 600;
                    display: inline-flex;
                    align-items: center;
                    gap: 6px;
                    padding: 4px 12px;
                    background: rgba(34, 197, 94, 0.1);
                    border-radius: 12px;
                    font-size: 13px;
                }
                .order-info-payment .pay-status-pending {
                    color: #d97706;
                    font-weight: 600;
                    display: inline-flex;
                    align-items: center;
                    gap: 6px;
                    padding: 4px 12px;
                    background: rgba(251, 191, 36, 0.1);
                    border-radius: 12px;
                    font-size: 13px;
                }
                .order-info-payment .pay-status-cash {
                    color: #64748b;
                    font-weight: 600;
                    display: inline-flex;
                    align-items: center;
                    gap: 6px;
                    padding: 4px 12px;
                    background: rgba(148, 163, 184, 0.1);
                    border-radius: 12px;
                    font-size: 13px;
                }
                .pay-order-btn {
                    display: inline-flex;
                    align-items: center;
                    justify-content: center;
                    gap: 6px;
                    padding: 8px 16px;
                    background: linear-gradient(135deg, #28C76F 0%, #22A55E 100%);
                    color: #ffffff;
                    border: none;
                    border-radius: 10px;
                    font-size: 14px;
                    font-weight: 600;
                    cursor: pointer;
                    transition: all 0.3s ease;
                    box-shadow: 0 4px 12px rgba(40, 199, 111, 0.25);
                }
                .pay-order-btn:hover {
                    transform: translateY(-2px);
                    box-shadow: 0 6px 20px rgba(40, 199, 111, 0.35);
                    background: linear-gradient(135deg, #22A55E 0%, #1E8E4F 100%);
                }
                .pay-order-btn:active {
                    transform: translateY(0);
                }
                .pay-order-btn svg {
                    flex-shrink: 0;
                }
            `;
            document.head.appendChild(styles);
        }
    }

    getStatusClass(status) {
        const statusMap = {
            'Ожидает выгрузки': 'status-pending',
            'В обработке': 'status-processing',
            'Готов к отправке': 'status-ready',
            'В пути': 'status-transit',
            'Доставлен': 'status-delivered',
            'Отменен': 'status-cancelled'
        };
        
        return statusMap[status] || 'status-unknown';
    }

    renderPaymentRow(order) {
        // Определяем тип оплаты из разных источников
        // Приоритет: sbp_payment_type (из таблицы payments) > reception.payment_type (из order_reception_details)
        let paymentType = '';

        if (order.sbp_payment_type) {
            paymentType = order.sbp_payment_type;
        } else if (order.reception && order.reception.payment_type) {
            paymentType = order.reception.payment_type;
        } else if (order.payment_type) {
            paymentType = order.payment_type;
        } else {
            paymentType = 'cash'; // по умолчанию наличные
        }

        const payUrl = order.sbp_payment_url || '';
        const rawStatus = (order.sbp_payment_status || '').toLowerCase();

        // Определяем статус оплаты
        let statusLabel = '';
        let statusClass = '';

        if (paymentType === 'sbp') {
            // Для СБП: оплачено / не оплачено
            statusLabel = rawStatus === 'paid' ? 'Оплачено' : 'Не оплачено';
            statusClass = rawStatus === 'paid' ? 'pay-status-paid' : 'pay-status-pending';
        } else {
            // Для наличных: ожидает оплаты при приёмке / оплачено
            statusLabel = rawStatus === 'paid' ? 'Оплачено' : 'Ожидает оплаты при приёмке';
            statusClass = rawStatus === 'paid' ? 'pay-status-paid' : 'pay-status-cash';
        }

        // Кнопка оплаты для СБП заказов (если не оплачено)
        let payAction = '';
        if (paymentType === 'sbp' && rawStatus !== 'paid') {
            // Показываем кнопку всегда для СБП
            // При клике функция openPaymentModal найдет ссылку из order или покажет ошибку
            payAction = `<button type="button" class="pay-order-btn" data-order-id="${order.order_id}">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                    <rect x="2" y="5" width="20" height="14" rx="2"/>
                    <line x1="2" y1="10" x2="22" y2="10"/>
                </svg>
                Оплатить
            </button>`;
        }

        // Определяем тип оплаты для отображения
        const paymentTypeLabel = paymentType === 'sbp' ? 'СБП' : 'Наличные';

        return `
            <div class="order-info-row order-info-payment">
                <span class="order-info-label">Оплата (${paymentTypeLabel}):</span>
                <span class="order-info-value">
                    <span class="${statusClass}">${statusLabel}</span>
                    ${payAction}
                </span>
            </div>
        `;
    }

    renderOrderActions(order) {
        const actions = [];

        // QR код для активных заказов
        if (!['Доставлен', 'Отменен'].includes(order.status)) {
            actions.push(`<button class="action-btn action-btn-secondary" onclick="window.OrdersManager.showQR('${order.qr_code}', ${order.order_id})">
                <i class="fas fa-qrcode"></i>
                QR-код / Печать
            </button>`);
        }

        // Отслеживание
        if (order.tracking_number) {
            actions.push(`<button class="action-btn action-btn-secondary" onclick="window.OrdersManager.trackOrder('${order.tracking_number}')">
                <i class="fas fa-map-marker-alt"></i>
                Отследить
            </button>`);
        }

        // Отмена для заказов в начальной стадии
        if (order.status === 'Ожидает выгрузки') {
            actions.push(`<button class="action-btn action-btn-secondary" onclick="window.OrdersManager.cancelOrder(${order.order_id})">
                <i class="fas fa-times"></i>
                Отменить
            </button>`);
        }

        // Удаление заказа до выгрузки
        if (this.canDeleteOrder(order)) {
            actions.push(`<button class="action-btn order-delete-btn" onclick="window.OrdersManager.deleteOrder(${order.order_id}, event)">
                <i class="fas fa-trash"></i>
                Удалить
            </button>`);
        }

        return actions;
    }

    showOrderDetails(orderId) {
        const order = this.orders.find(o => o.order_id === orderId);
        if (!order) return;

        const marketplaces = this.getOrderMarketplaces(order);
        const marketplacesDisplay = marketplaces.length ? marketplaces.join(', ') : '—';

        const modal = document.getElementById('orderDetailsModal');
        const content = document.getElementById('orderDetailsContent');

        if (!content) return;

        const detailActions = this.renderDetailActions(order);
        const hasDetailActions = detailActions.trim().length > 0;

        // Проверяем наличие данных водителя и формируем плейсхолдеры
        const schedule = order.schedule || {};
        
        const acceptDate = schedule.accept_date || '';
        const formattedAcceptDate = acceptDate ? window.utils.formatDate(acceptDate) : '';
        
        // Функция для получения плейсхолдера: "Будет [дата выезда] после 20:00"
        const getDriverPlaceholder = () => {
            if (formattedAcceptDate) {
                return `Будет ${formattedAcceptDate} после 20:00`;
            }
            return '—';
        };

        // Функция для проверки, является ли значение валидным (не пустое и не "1")
        const isValidDriverValue = (value) => {
        // Функция для проверки, является ли значение валидным (не пустое и не "1")
        const isValidDriverValue = (value) => {
            if (!value) return false;
            const trimmed = String(value).trim();
            return trimmed !== "" && trimmed !== "1";
        };

        const driverName = isValidDriverValue(schedule.driver_name) ? schedule.driver_name : getDriverPlaceholder();
            const trimmed = String(value).trim();
            return trimmed !== "" && trimmed !== "1";
        };

        // Определяем значения для полей водителя
        const driverName = isValidDriverValue(schedule.driver_name) ? schedule.driver_name : getDriverPlaceholder();
        const driverPhone = isValidDriverValue(schedule.driver_phone) 
            ? schedule.driver_phone 
            : SUPPORT_PHONE_NUMBER;
        const driverPhoneHref = isValidDriverValue(schedule.driver_phone) 
            ? `tel:${schedule.driver_phone}` 
            : SUPPORT_PHONE_HREF;
        const carBrand = isValidDriverValue(schedule.car_brand) 
            ? schedule.car_brand 
            : getDriverPlaceholder();
        const carNumber = isValidDriverValue(schedule.car_number) 
            ? schedule.car_number 
            : getDriverPlaceholder();

        content.innerHTML = `
            <div class="order-details">
                <div class="details-header">
                    <h4>Заказ #${order.order_id}</h4>
                    <span class="order-status ${this.getStatusClass(order.status)}">${order.status}</span>
                </div>

                <div class="details-groups">
                    <section class="details-group">
                        <h5>Основная информация</h5>
                        <ul class="details-list">
                            <li class="details-list-item">
                                <span class="details-label">Дата создания</span>
                                <span class="details-value">${window.utils.formatDate(order.order_date)}</span>
                            </li>
                            <li class="details-list-item">
                                <span class="details-label">Компания</span>
                                <span class="details-value">${order.company_name}</span>
                            </li>
                            <li class="details-list-item">
                                <span class="details-label">Магазин</span>
                                <span class="details-value">${order.store_name}</span>
                            </li>
                            <li class="details-list-item">
                                <span class="details-label">Тип упаковки</span>
                                <span class="details-value">${order.packaging_type || '—'}</span>
                            </li>
                            <li class="details-list-item">
                                <span class="details-label">Количество</span>
                                <span class="details-value">${order.reception?.boxes ?? 0} шт.</span>
                            </li>
                            <li class="details-list-item">
                                <span class="details-label">Стоимость</span>
                                <span class="details-value">${window.utils.formatCurrency(order.reception?.payment ?? 0)}</span>
                            </li>
                        </ul>
                    </section>

                    <section class="details-group">
                        <h5>Доставка</h5>
                        <ul class="details-list">
                            <li class="details-list-item">
                                <span class="details-label">Маршрут</span>
                                <span class="details-value">${order.schedule?.city || '—'} → ${order.schedule?.warehouses || '—'}</span>
                            </li>
                            <li class="details-list-item">
                                <span class="details-label">Дата выезда</span>
                                <span class="details-value">${formattedAcceptDate || '—'}</span>
                            </li>
                            <li class="details-list-item">
                                <span class="details-label">Дата сдачи</span>
                                <span class="details-value">${window.utils.formatDate(order.schedule?.delivery_date)}</span>
                            </li>
                            <li class="details-list-item">
                                <span class="details-label">Маркетплейсы</span>
                                <span class="details-value">${marketplacesDisplay}</span>
                            </li>
                            ${order.tracking_number ? `
                                <li class="details-list-item">
                                    <span class="details-label">Трек-номер</span>
                                    <span class="details-value">${order.tracking_number}</span>
                                </li>
                            ` : ''}
                        </ul>
                    </section>

                    <section class="details-group">
                        <h5>Водитель</h5>
                        <ul class="details-list">
                            <li class="details-list-item">
                                <span class="details-label">Имя</span>
                                <span class="details-value">${driverName}</span>
                            </li>
                            <li class="details-list-item">
                                <span class="details-label">Телефон</span>
                                <span class="details-value"><a href="${driverPhoneHref}">${driverPhone}</a></span>
                            </li>
                            <li class="details-list-item">
                                <span class="details-label">Марка авто</span>
                                <span class="details-value">${carBrand}</span>
                            </li>
                            <li class="details-list-item">
                                <span class="details-label">Номер авто</span>
                                <span class="details-value">${carNumber}</span>
                            </li>
                        </ul>
                    </section>

                    ${order.comment ? `
                        <section class="details-group">
                            <h5>Комментарий</h5>
                            <p class="comment-text">${order.comment}</p>
                        </section>
                    ` : ''}

                </div>

                ${hasDetailActions ? `
                    <div class="modal-actions">
                        ${detailActions}
                    </div>
                ` : ''}
            </div>
        `;

        // Добавляем стили
        if (!document.getElementById('orderDetailsStyles')) {
            const styles = document.createElement('style');
            styles.id = 'orderDetailsStyles';
            styles.textContent = `
                .order-details {
                    display: flex;
                    flex-direction: column;
                    gap: 16px;
                }
                .details-header {
                    display: flex;
                    justify-content: space-between;
                    align-items: center;
                    padding-bottom: 16px;
                    border-bottom: 1px solid var(--border-light);
                }
                .details-header h4 {
                    font-size: 1.3rem;
                    font-weight: 700;
                    color: var(--text-primary);
                }
                .details-groups {
                    display: grid;
                    grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
                    gap: 16px;
                    align-items: start;
                }
                .details-group {
                    display: flex;
                    flex-direction: column;
                    gap: 8px;
                }
                .details-list {
                    list-style: none;
                    margin: 0;
                    padding: 0;
                    display: flex;
                    flex-direction: column;
                    gap: 4px;
                }
                .details-list-item {
                    display: flex;
                    align-items: flex-start;
                    justify-content: space-between;
                    gap: 12px;
                    padding: 6px 0;
                    border-bottom: 1px solid rgba(0, 0, 0, 0.08);
                }
                .details-list-item:last-child {
                    border-bottom: none;
                }
                .details-label {
                    font-size: 0.9rem;
                    color: var(--text-secondary);
                    font-weight: 500;
                    flex: 0 0 140px;
                    text-align: left;
                }
                .details-label::after {
                    content: ':';
                    margin-left: 4px;
                    color: var(--text-secondary);
                }
                .details-value {
                    font-size: 0.95rem;
                    color: var(--text-primary);
                    font-weight: 500;
                    line-height: 1.45;
                    flex: 1;
                    text-align: right;
                    word-break: break-word;
                    overflow-wrap: anywhere;
                }
                .details-value a {
                    color: var(--accent, var(--primary));
                    text-decoration: none;
                }
                .details-value a:hover {
                    text-decoration: underline;
                }
                .modal-actions {
                    display: flex;
                    flex-wrap: wrap;
                    gap: 12px;
                    justify-content: flex-end;
                    margin-top: 16px;
                    padding-top: 16px;
                    border-top: 1px solid var(--border-light);
                }
                .modal-actions .action-btn {
                    flex: 1 1 auto;
                    min-width: 160px;
                }
                .details-group h5 {
                    font-size: 1rem;
                    font-weight: 600;
                    color: var(--text-primary);
                    margin-bottom: 10px;
                    padding-bottom: 4px;
                    border-bottom: 1px solid var(--border-light);
                }
                .comment-text {
                    background: var(--bg-secondary);
                    padding: 12px;
                    border-radius: var(--radius);
                    font-style: italic;
                    color: var(--text-secondary);
                }
                .status-pending { background: #fef3c7; color: #92400e; }
                .status-processing { background: #dbeafe; color: #1e40af; }
                .status-ready { background: #dcfce7; color: #166534; }
                .status-transit { background: #e0e7ff; color: #3730a3; }
                .status-delivered { background: #f0fdf4; color: #15803d; }
                .status-cancelled { background: #fef2f2; color: #991b1b; }
                @media (min-width: 769px) {
                    .order-details {
                        gap: 12px;
                    }
                    .details-header {
                        padding-bottom: 12px;
                    }
                    .details-header .order-status {
                        border: 1px solid #dcdcdc;
                        border-radius: 8px;
                        padding: 6px 14px;
                        background-clip: padding-box;
                    }
                    .details-list-item {
                        padding: 4px 0;
                    }
                    .modal-actions {
                        padding-top: 12px;
                    }
                }
                @media (max-width: 600px) {
                    .order-details {
                        gap: 12px;
                    }
                    .details-header {
                        flex-direction: column;
                        align-items: flex-start;
                        gap: 8px;
                        padding-bottom: 12px;
                    }
                    .details-header h4 {
                        font-size: 1.15rem;
                    }
                    .details-groups {
                        grid-template-columns: 1fr;
                        gap: 12px;
                    }
                    .details-group {
                        gap: 6px;
                    }
                    .details-list {
                        gap: 2px;
                    }
                    .details-list-item {
                        flex-direction: column;
                        align-items: flex-start;
                        padding: 4px 0;
                        gap: 6px;
                    }
                    .details-label {
                        flex: 0 0 auto;
                        text-align: left;
                        font-size: 0.85rem;
                    }
                    .details-label::after {
                        display: none;
                    }
                    .details-value {
                        width: 100%;
                        text-align: left;
                        font-size: 0.9rem;
                    }
                    .modal-actions {
                        flex-direction: column;
                        align-items: stretch;
                        gap: 8px;
                        margin-top: 12px;
                        padding-top: 12px;
                    }
                    .modal-actions .action-btn {
                        width: 100%;
                    }
                }
                @media (min-width: 601px) and (max-width: 768px) {
                    .order-details {
                        gap: 12px;
                    }
                    .details-header {
                        flex-direction: column;
                        align-items: flex-start;
                        gap: 8px;
                        padding-bottom: 12px;
                    }
                    .details-header h4 {
                        font-size: 1.15rem;
                    }
                    .details-groups {
                        grid-template-columns: 1fr;
                        gap: 12px;
                    }
                    .details-group {
                        gap: 6px;
                    }
                    .details-list {
                        gap: 2px;
                    }
                    .details-list-item {
                        flex-direction: column;
                        align-items: flex-start;
                        padding: 4px 0;
                        gap: 6px;
                    }
                    .details-label {
                        flex: 0 0 auto;
                        text-align: left;
                        font-size: 0.85rem;
                    }
                    .details-label::after {
                        display: none;
                    }
                    .details-value {
                        width: 100%;
                        text-align: left;
                        font-size: 0.9rem;
                    }
                    .modal-actions {
                        flex-direction: column;
                        align-items: stretch;
                        gap: 8px;
                        margin-top: 12px;
                        padding-top: 12px;
                    }
                    .modal-actions .action-btn {
                        width: 100%;
                    }
                }
            `;
            document.head.appendChild(styles);
        }

        window.app.openModal(modal);
    }

    renderDetailActions(order) {
        const actions = [];

        if (order.tracking_number) {
            actions.push(`
                <button class="action-btn action-btn-secondary" onclick="window.OrdersManager.trackOrder('${order.tracking_number}')">
                    <i class="fas fa-map-marker-alt"></i>
                    Отследить
                </button>
            `);
        }

        if (order.status === 'Ожидает выгрузки') {
            actions.push(`
                <button class="action-btn action-btn-secondary" onclick="window.OrdersManager.cancelOrder(${order.order_id})">
                    <i class="fas fa-times"></i>
                    Отменить заказ
                </button>
            `);
        }

        return actions.join('');
    }


    showQR(qrCode, orderId) {
        const qrModal = document.createElement('div');
        qrModal.className = 'modal active';
        qrModal.setAttribute('role', 'dialog');
        qrModal.setAttribute('aria-modal', 'true');
        qrModal.setAttribute('aria-label', `QR-код заказа №${orderId}`);

        qrModal.innerHTML = `
            <div class="modal-content modal-content--compact qr-modal">
                <div class="modal-header">
                    <div class="modal-title">
                        <span class="modal-eyebrow">Заявка оформлена</span>
                        <h3>Заказ №${orderId}</h3>
                    </div>
                    <button type="button" class="modal-close" data-action="close-modal" aria-label="Закрыть модальное окно">
                        <span class="modal-close__icon" aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    <div class="qr-preview">
                        <div class="qr-preview__glow"></div>
                        <div class="qr-code" id="qrCodeModal" aria-hidden="true"></div>
                    </div>
                    <p class="qr-message">Готово! Покажите QR-код сотруднику при сдаче товара.</p>
                    <div class="qr-hint">
                        <i class="fas fa-mobile-alt" aria-hidden="true"></i>
                        <span>Сохраните изображение, чтобы быстро найти его даже без доступа в интернет.</span>
                    </div>
                </div>
                <div class="modal-footer qr-actions">
                    <button type="button" class="action-btn action-btn-secondary qr-action-print">
                        <i class="fas fa-print"></i>
                        Распечатать
                    </button>
                    <button type="button" class="action-btn action-btn-primary qr-action-download">
                        <i class="fas fa-download"></i>
                        Сохранить
                    </button>
                    <button type="button" class="action-btn action-btn-secondary qr-action-close" data-action="close-modal">
                        <i class="fas fa-times-circle"></i>
                        Закрыть
                    </button>
                </div>
            </div>
        `;

        const modalContent = qrModal.querySelector('.qr-modal');

        const handleResize = () => {
            if (!modalContent) {
                return;
            }

            const isMobileLayout = window.matchMedia('(max-width: 480px)').matches || window.innerHeight < 700;
            modalContent.classList.toggle('qr-modal--mobile', isMobileLayout);
        };

        const closeModal = () => {
            if (!qrModal.isConnected) {
                return;
            }

            document.removeEventListener('keydown', handleKeydown);
            window.removeEventListener('resize', handleResize);

            qrModal.remove();

            if (!document.querySelector('.modal.active')) {
                document.body.classList.remove('modal-open');
            }
        };

        const handleKeydown = (event) => {
            if (event.key === 'Escape' || event.key === 'Esc') {
                event.preventDefault();
                closeModal();
            }
        };

        qrModal.addEventListener('click', (event) => {
            if (event.target === qrModal) {
                closeModal();
            }
        });

        document.body.appendChild(qrModal);
        document.body.classList.add('modal-open');
        document.addEventListener('keydown', handleKeydown);

        handleResize();
        window.addEventListener('resize', handleResize);

        const closeButtons = qrModal.querySelectorAll('[data-action="close-modal"]');
        closeButtons.forEach((button) => {
            button.addEventListener('click', closeModal);
        });

        const focusCloseButton = () => {
            const primaryClose = qrModal.querySelector('.modal-close');
            if (primaryClose) {
                primaryClose.focus();
            }
        };

        if (typeof queueMicrotask === 'function') {
            queueMicrotask(focusCloseButton);
        } else {
            setTimeout(focusCloseButton, 0);
        }

        let qrDataURL = '';
        let qrGenerationError = null;
        let qrDataPromise = null;

        const qrContainer = document.getElementById('qrCodeModal');
        if (qrContainer) {
            qrContainer.setAttribute('aria-hidden', 'true');
        }

        if (window.QRCode) {
            qrDataPromise = prepareQrDataUrl(qrCode)
                .then((dataUrl) => {
                    if (dataUrl) {
                        qrDataURL = dataUrl;
                        if (qrContainer && qrContainer.isConnected) {
                            const qrImage = document.createElement('img');
                            qrImage.src = dataUrl;
                            qrImage.alt = `QR-код для заказа №${orderId}`;
                            qrImage.setAttribute('decoding', 'async');
                            qrImage.classList.add('qr-code__image');

                            qrContainer.innerHTML = '';
                            qrContainer.classList.add('qr-code--ready');
                            qrContainer.appendChild(qrImage);
                            qrContainer.removeAttribute('aria-hidden');
                        }
                    }
                    return dataUrl;
                })
                .catch((error) => {
                    qrGenerationError = error;
                    if (qrContainer && qrContainer.isConnected) {
                        qrContainer.textContent = 'Не удалось сгенерировать QR-код';
                        qrContainer.removeAttribute('aria-hidden');
                    }
                    return null;
                });
        } else {
            qrGenerationError = new Error('QRCode library is not available');
            if (qrContainer && qrContainer.isConnected) {
                qrContainer.textContent = 'Не удалось сгенерировать QR-код';
                qrContainer.removeAttribute('aria-hidden');
            }
            qrDataPromise = Promise.resolve(null);
        }

        const printButton = qrModal.querySelector('.qr-action-print');
        printButton?.addEventListener('click', async () => {
            if (!qrDataPromise && !qrDataURL) {
                if (window.app?.showError) {
                    window.app.showError('Не удалось подготовить QR-код для печати');
                }
                return;
            }

            printButton.disabled = true;

            const printWindow = window.open('', '_blank');
            if (!printWindow) {
                printButton.disabled = false;
                if (window.app?.showError) {
                    window.app.showError('Не удалось открыть окно для печати');
                }
                return;
            }

            try {
                const dataUrl = qrDataURL || await qrDataPromise;
                if (!dataUrl) {
                    throw qrGenerationError || new Error('QR-код недоступен');
                }
                qrDataURL = dataUrl;

                printWindow.document.write(`
                    <html>
                        <head>
                            <title>Печать QR-кода</title>
                            <style>
                                body { margin: 0; display: flex; align-items: center; justify-content: center; height: 100vh; }
                                img { max-width: 100%; max-height: 100%; }
                            </style>
                        </head>
                        <body>
                            <img id="qrPrintImage" src="${dataUrl}" alt="QR Code" />
                        </body>
                    </html>
                `);
                printWindow.document.close();

                const triggerPrint = () => {
                    printWindow.focus();
                    printWindow.print();
                };

                const printImage = printWindow.document.getElementById('qrPrintImage');
                if (printImage) {
                    if (printImage.complete) {
                        triggerPrint();
                    } else {
                        printImage.addEventListener('load', triggerPrint, { once: true });
                    }
                } else {
                    triggerPrint();
                }

                printWindow.addEventListener('afterprint', () => {
                    printWindow.close();
                }, { once: true });
            } catch (error) {
                printWindow.close();
                if (window.app?.showError) {
                    window.app.showError('Не удалось подготовить QR-код для печати');
                }
            } finally {
                printButton.disabled = false;
            }
        });

        const downloadButton = qrModal.querySelector('.qr-action-download');
        downloadButton?.addEventListener('click', async () => {
            if (!qrDataPromise && !qrDataURL) {
                if (window.app?.showError) {
                    window.app.showError('Не удалось подготовить QR-код для сохранения');
                }
                return;
            }

            downloadButton.disabled = true;

            try {
                const dataUrl = qrDataURL || await qrDataPromise;
                if (!dataUrl) {
                    throw qrGenerationError || new Error('QR-код недоступен');
                }
                qrDataURL = dataUrl;

                const link = document.createElement('a');
                link.href = dataUrl;
                link.download = `order-${orderId}-qr.png`;
                document.body.appendChild(link);
                link.click();
                document.body.removeChild(link);
            } catch (error) {
                if (window.app?.showError) {
                    window.app.showError('Не удалось подготовить QR-код для сохранения');
                }
            } finally {
                downloadButton.disabled = false;
            }
        });
    }

    trackOrder(trackingNumber) {
        // Симуляция отслеживания
        const trackingInfo = {
            number: trackingNumber,
            status: 'В пути',
            location: 'Сортировочный центр Ростов-на-Дону',
            lastUpdate: new Date(),
            events: [
                { date: '2025-01-10 09:00', event: 'Заказ принят к обработке', location: 'Махачкала' },
                { date: '2025-01-10 14:30', event: 'Товар упакован', location: 'Махачкала' },
                { date: '2025-01-11 08:15', event: 'Отправлен с сортировочного центра', location: 'Махачкала' },
                { date: '2025-01-12 16:45', event: 'Прибыл в сортировочный центр', location: 'Ростов-на-Дону' },
                { date: '2025-01-13 10:20', event: 'В пути на склад назначения', location: 'Москва' }
            ]
        };

        this.showTrackingModal(trackingInfo);
    }

    showTrackingModal(tracking) {
        const trackingModal = document.createElement('div');
        trackingModal.className = 'modal active';
        trackingModal.innerHTML = `
            <div class="modal-content">
                <div class="modal-header">
                    <h3>Отслеживание заказа</h3>
                    <button type="button" class="modal-close" onclick="this.closest('.modal').remove()" aria-label="Закрыть модальное окно">
                        <span class="modal-close__icon" aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    <div class="tracking-info">
                        <div class="tracking-header">
                            <div class="tracking-number">Трек-номер: ${tracking.number}</div>
                            <div class="tracking-status">${tracking.status}</div>
                        </div>
                        <div class="tracking-location">
                            <i class="fas fa-map-marker-alt"></i>
                            Текущее местоположение: ${tracking.location}
                        </div>
                        <div class="tracking-updated">
                            Обновлено: ${window.utils.formatDateTime(tracking.lastUpdate)}
                        </div>
                    </div>

                    <div class="tracking-timeline">
                        <h4>История перемещений</h4>
                        <div class="timeline">
                            ${tracking.events.map((event, index) => `
                                <div class="timeline-item ${index === 0 ? 'active' : ''}">
                                    <div class="timeline-dot"></div>
                                    <div class="timeline-content">
                                        <div class="timeline-date">${event.date}</div>
                                        <div class="timeline-event">${event.event}</div>
                                        <div class="timeline-location">${event.location}</div>
                                    </div>
                                </div>
                            `).join('')}
                        </div>
                    </div>
                </div>
            </div>
        `;

        document.body.appendChild(trackingModal);

        // Добавляем стили для отслеживания
        if (!document.getElementById('trackingStyles')) {
            const styles = document.createElement('style');
            styles.id = 'trackingStyles';
            styles.textContent = `
                .tracking-info {
                    background: var(--bg-secondary);
                    padding: 16px;
                    border-radius: var(--radius);
                    margin-bottom: 20px;
                }
                .tracking-header {
                    display: flex;
                    justify-content: space-between;
                    align-items: center;
                    margin-bottom: 8px;
                }
                .tracking-number {
                    font-weight: 600;
                    color: var(--text-primary);
                }
                .tracking-status {
                    background: var(--primary);
                    color: white;
                    padding: 4px 12px;
                    border-radius: 12px;
                    font-size: 0.8rem;
                    font-weight: 600;
                }
                .tracking-location {
                    color: var(--text-secondary);
                    margin-bottom: 4px;
                }
                .tracking-location i {
                    margin-right: 6px;
                    color: var(--primary);
                }
                .tracking-updated {
                    font-size: 0.8rem;
                    color: var(--text-light);
                }
                .tracking-timeline h4 {
                    font-size: 1rem;
                    font-weight: 600;
                    margin-bottom: 16px;
                    color: var(--text-primary);
                }
                .timeline {
                    position: relative;
                }
                .timeline::before {
                    content: '';
                    position: absolute;
                    left: 15px;
                    top: 0;
                    bottom: 0;
                    width: 2px;
                    background: var(--border);
                }
                .timeline-item {
                    position: relative;
                    padding-left: 40px;
                    margin-bottom: 20px;
                }
                .timeline-dot {
                    position: absolute;
                    left: 8px;
                    top: 4px;
                    width: 14px;
                    height: 14px;
                    border-radius: 50%;
                    background: var(--border);
                    border: 3px solid white;
                }
                .timeline-item.active .timeline-dot {
                    background: var(--primary);
                }
                .timeline-date {
                    font-size: 0.8rem;
                    color: var(--text-secondary);
                    margin-bottom: 2px;
                }
                .timeline-event {
                    font-weight: 500;
                    color: var(--text-primary);
                    margin-bottom: 2px;
                }
                .timeline-location {
                    font-size: 0.8rem;
                    color: var(--text-light);
                }
            `;
            document.head.appendChild(styles);
        }

        // Закрытие по клику на оверлей
        trackingModal.addEventListener('click', (e) => {
            if (e.target === trackingModal) {
                trackingModal.remove();
            }
        });
    }

    async deleteOrder(orderId, event) {
        event?.stopPropagation?.();
        event?.preventDefault?.();

        const showError = (message) => {
            if (window.app?.showError) {
                window.app.showError(message);
            } else {
                alert(message);
            }
        };

        const showSuccess = (message) => {
            if (window.app?.showSuccess) {
                window.app.showSuccess(message);
            } else {
                alert(message);
            }
        };

        const order = this.orders.find(o => o.order_id === orderId);

        if (!order) {
            showError('Заказ не найден');
            return;
        }

        if (!this.canDeleteOrder(order)) {
            showError('Удаление возможно только до выгрузки товара');
            return;
        }

        const confirmed = confirm('Вы уверены, что хотите удалить этот заказ?');
        if (!confirmed) return;

        try {
            const response = await fetch('../delete_order.php', {
                method: 'POST',
                body: JSON.stringify({ order_id: orderId }),
                headers: { 'Content-Type': 'application/json' },
                credentials: 'include'
            });

            let result;
            try {
                result = await response.json();
            } catch (jsonError) {
                throw new Error('Некорректный ответ сервера');
            }

            if (!response.ok || !result.success) {
                throw new Error(result?.message || 'Не удалось удалить заказ');
            }

            this.orders = this.orders.filter(o => o.order_id !== orderId);
            this.filterOrders();
            this.renderOrders();
            showSuccess(result?.message || 'Заказ удалён');
        } catch (error) {
            showError(error.message || 'Не удалось удалить заказ');
        }
    }

    async cancelOrder(orderId) {
        const confirmed = confirm('Вы уверены, что хотите отменить этот заказ?');
        if (!confirmed) return;

        try {
            // Симуляция отмены заказа
            const order = this.orders.find(o => o.order_id === orderId);
            if (order) {
                order.status = 'Отменен';
                this.filterOrders();
                this.renderOrders();
                window.app.showSuccess('Заказ успешно отменен');
            }
        } catch (error) {
            window.app.showError('Не удалось отменить заказ');
        }
    }

    async openPaymentModal(orderId) {
        // Проверяем наличие функции showSuccessModal
        if (typeof window.showSuccessModal !== 'function') {
            window.app?.showError('Ошибка открытия окна оплаты');
            return;
        }

        try {
            // Загружаем свежие данные заказа с сервера (чтобы получить актуальную ссылку на оплату)
            const response = await fetch(`/get_orders.php?order_id=${orderId}`);
            const data = await response.json();

            if (!data.success || !data.orders || data.orders.length === 0) {
                throw new Error('Не удалось загрузить данные заказа');
            }

            const order = data.orders[0];

            // Получаем данные для модального окна
            const qrCode = order.qr_code || '';
            const paymentAmount = order.reception?.payment || order.payment_amount || 0;
            const paymentMethod = order.sbp_payment_type || order.reception?.payment_type || 'cash';
            const paymentQr = order.sbp_payment_qr || '';
            const paymentUrl = order.sbp_payment_url || '';
            const paymentExternalId = order.sbp_payment_external_id || '';

            // Открываем модальное окно оплаты
            window.showSuccessModal(
                qrCode,
                paymentAmount,
                paymentMethod,
                paymentQr,
                paymentUrl,
                null, // modalIdOverride
                paymentExternalId
            );
        } catch (error) {
            window.app?.showError('Не удалось открыть окно оплаты: ' + error.message);
        }
    }
}

// Инициализация после загрузки DOM
document.addEventListener('DOMContentLoaded', () => {
    window.OrdersManager = new OrdersManager();
});
