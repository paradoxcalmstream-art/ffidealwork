// ===== PERFORMANCE UTILITIES =====
function throttle(func, limit) {
  let inThrottle;
  return function(...args) {
    if (!inThrottle) {
      func.apply(this, args);
      inThrottle = true;
      setTimeout(() => inThrottle = false, limit);
    }
  };
}

// ===== STATE & CACHE =====
const deliveryPageState = {
  statusFilter: '',
  cityFilter: '',
  delivererId: 0,
  orderCache: new Map(),
  qrCodeCache: new Map(),
  nextCursor: null,
  pageLimit: 20,
  isLoading: false,
  isRefreshing: false,
  hasMore: false,
  loadedPickupIds: new Set(),
  isStatsLoading: false
};

const MAX_CACHE_SIZE = 100;
const POLL_INTERVAL_MS = 30000;

function clearCacheIfNeeded(cache) {
  if (cache.size > MAX_CACHE_SIZE) {
    const firstKey = cache.keys().next().value;
    cache.delete(firstKey);
  }
}

// ===== INITIALIZATION =====
function initDeliverPage(filter, city, delivererId) {
  deliveryPageState.statusFilter = filter || 'active';
  deliveryPageState.cityFilter = city || 'all';
  deliveryPageState.delivererId = Number(delivererId) || 0;

  initToastContainer();
  initEventDelegation();
  bootstrapInitialState();
  initLoadMoreControls();
  initStatsSection();
  initializePickupStream();
  startPickupPolling();
}

// ===== TOAST NOTIFICATIONS =====
function initToastContainer() {
  if (document.querySelector('.toast-container')) return;
  const container = document.createElement('div');
  container.className = 'toast-container';
  document.body.appendChild(container);
}

function showToast(message, variant = 'info') {
  const container = document.querySelector('.toast-container');
  if (!container) return;

  const toast = document.createElement('div');
  toast.className = 'toast' + (variant === 'warning' ? ' toast--warning' : '');
  toast.textContent = message;
  container.appendChild(toast);

  setTimeout(() => {
    toast.style.opacity = '0';
    setTimeout(() => toast.remove(), 300);
  }, 4200);
}

// ===== EVENT DELEGATION =====
function initEventDelegation() {
  const pickupList = document.getElementById('pickup-list');
  if (!pickupList) return;

  pickupList.addEventListener('click', e => {
    const card = e.target.closest('.card');
    if (!card) return;

    if (e.target.closest('.btn')) return;

    const orderId = card.dataset.orderId;
    const goods = card.dataset.goodsList || '';
    const requestedAt = card.dataset.requestedAt || '';
    const acceptTime = card.dataset.acceptTime || '';
    const contactName = card.dataset.contactName || '';
    const contactPhone = card.dataset.contactPhone || '';
    const address = card.dataset.address || '';
    const scheduleAcceptDate = card.dataset.scheduleAcceptDate || '';

    openOrderModal(orderId, goods, requestedAt, acceptTime, contactName, contactPhone, address, scheduleAcceptDate);
  });
}

// ===== LOAD MORE / PAGINATION =====
function initLoadMoreControls() {
  const loadMoreBtn = document.getElementById('load-more-btn');
  if (!loadMoreBtn) return;

  loadMoreBtn.addEventListener('click', () => loadMorePickups('button'));
  window.addEventListener('scroll', throttle(() => {
    if (deliveryPageState.isLoading || !deliveryPageState.hasMore) return;
    const scrollPosition = window.innerHeight + window.scrollY;
    if (scrollPosition + 200 >= document.body.offsetHeight) {
      loadMorePickups('scroll');
    }
  }, 300));
}

function toggleLoadMoreButton() {
  const loadMoreBtn = document.getElementById('load-more-btn');
  if (!loadMoreBtn) return;

  if (!deliveryPageState.hasMore || !deliveryPageState.nextCursor) {
    loadMoreBtn.disabled = true;
    loadMoreBtn.textContent = 'Больше заявок нет';
    loadMoreBtn.classList.add('tab--active');
  } else {
    loadMoreBtn.disabled = false;
    loadMoreBtn.textContent = 'Загрузить ещё';
    loadMoreBtn.classList.remove('tab--active');
  }
}

async function loadMorePickups(source) {
  if (deliveryPageState.isLoading || !deliveryPageState.nextCursor || !deliveryPageState.hasMore) return;

  const loadMoreBtn = document.getElementById('load-more-btn');
  if (loadMoreBtn) {
    loadMoreBtn.disabled = true;
    loadMoreBtn.textContent = 'Загрузка...';
  }

  deliveryPageState.isLoading = true;

  try {
    const params = new URLSearchParams({
      filter: deliveryPageState.statusFilter,
      city: deliveryPageState.cityFilter,
      limit: deliveryPageState.pageLimit,
      last_id: deliveryPageState.nextCursor
    });

    const response = await fetch(`/api/deliver_pickups.php?${params.toString()}`);
    const data = await response.json();

    if (!data.success) {
      showToast('Не удалось загрузить заявки', 'warning');
      return;
    }

    if (Array.isArray(data.pickups) && data.pickups.length) {
      appendPickups(data.pickups);
    } else if (source === 'button') {
      showToast('Больше заявок нет');
    }

    deliveryPageState.nextCursor = data.next_cursor ? Number(data.next_cursor) : null;
    deliveryPageState.hasMore = Boolean(data.has_more);
  } catch (err) {
    console.error('Ошибка загрузки следующей страницы', err);
    showToast('Ошибка загрузки данных', 'warning');
  } finally {
    deliveryPageState.isLoading = false;
    toggleLoadMoreButton();
  }
}

// ===== INITIAL DATA BOOTSTRAP =====
function bootstrapInitialState() {
  const pickupList = document.getElementById('pickup-list');
  if (!pickupList) return;

  const nextCursorAttr = pickupList.getAttribute('data-next-cursor');
  const limitAttr = pickupList.getAttribute('data-limit');
  const hasMoreAttr = pickupList.getAttribute('data-has-more');

  deliveryPageState.nextCursor = nextCursorAttr ? Number(nextCursorAttr) : null;
  deliveryPageState.pageLimit = limitAttr ? Number(limitAttr) : deliveryPageState.pageLimit;
  deliveryPageState.hasMore = hasMoreAttr === '1';

  pickupList.querySelectorAll('article[id^="pickup_"]').forEach(card => {
    const id = Number(card.id.replace('pickup_', ''));
    if (!Number.isNaN(id)) {
      deliveryPageState.loadedPickupIds.add(id);
    }
  });

  toggleLoadMoreButton();
}

// ===== STATS SECTION =====
function initStatsSection() {
  const refreshBtn = document.getElementById('stats-refresh');
  if (refreshBtn) {
    refreshBtn.addEventListener('click', () => fetchAndRenderStats('manual'));
  }

  fetchAndRenderStats('init');
}

async function fetchAndRenderStats(source = 'init') {
  const section = document.getElementById('stats-section');
  if (!section) return;

  setStatsLoading(true);

  try {
    const response = await fetch('/api/deliver_stats.php');
    const contentType = response.headers.get('content-type') || '';
    const isJson = contentType.toLowerCase().includes('application/json');

    if (!response.ok) {
      if (source === 'manual') {
        showToast('Не удалось загрузить статистику', 'warning');
      }
      if (!isJson) return;

      const errorPayload = await response.json().catch(() => null);
      console.error('Ошибка ответа статистики', errorPayload || response.statusText);
      return;
    }

    if (!isJson) {
      if (source === 'manual') {
        showToast('Сервер вернул некорректный формат ответа', 'warning');
      }
      return;
    }

    const data = await response.json().catch(() => null);

    if (!data || !data.success || !data.periods) {
      if (source === 'manual') {
        showToast('Не удалось загрузить статистику', 'warning');
      }
      return;
    }

    renderStatsCards(data.periods);
  } catch (err) {
    console.error('Ошибка загрузки статистики', err);
    if (source === 'manual') {
      showToast('Ошибка загрузки статистики', 'warning');
    }
  } finally {
    setStatsLoading(false);
  }
}

function setStatsLoading(isLoading) {
  deliveryPageState.isStatsLoading = isLoading;
  const section = document.getElementById('stats-section');
  const refreshBtn = document.getElementById('stats-refresh');

  if (section) {
    section.classList.toggle('stats--loading', isLoading);
  }

  if (refreshBtn) {
    refreshBtn.disabled = isLoading;
    refreshBtn.textContent = isLoading ? 'Загрузка...' : 'Обновить';
  }
}

function renderStatsCards(periods) {
  const cardsContainer = document.getElementById('stats-cards');
  const emptyState = document.getElementById('stats-empty');
  if (!cardsContainer) return;

  let hasData = false;

  cardsContainer.querySelectorAll('.stats-card').forEach(card => {
    const periodKey = card.dataset.period;
    const stats = periods[periodKey] || {};
    const completed = Number(stats.completed || 0);
    const avgMinutes = stats.avg_completion_minutes !== null && stats.avg_completion_minutes !== undefined
      ? Number(stats.avg_completion_minutes)
      : null;
    const onTimeTotal = Number(stats.on_time_total || 0);
    const onTimeCount = Number(stats.on_time_count || 0);
    const onTimeRate = onTimeTotal > 0 ? Math.round((onTimeCount / onTimeTotal) * 100) : null;

    const completedNode = card.querySelector('[data-metric="completed"]');
    const avgNode = card.querySelector('[data-metric="avg_time"]');
    const onTimeNode = card.querySelector('[data-metric="on_time"]');
    const barNode = card.querySelector('[data-metric="on_time_bar"]');

    if (completedNode) completedNode.textContent = completed;
    if (avgNode) avgNode.textContent = avgMinutes !== null ? formatMinutesToHuman(avgMinutes) : '—';
    if (onTimeNode) {
      onTimeNode.textContent = onTimeRate !== null
        ? `${onTimeRate}% (${onTimeCount}/${onTimeTotal})`
        : '—';
    }
    if (barNode) {
      const width = onTimeRate !== null ? Math.min(100, Math.max(0, onTimeRate)) : 0;
      barNode.style.width = `${width}%`;
    }

    if (completed > 0 || onTimeTotal > 0) {
      hasData = true;
    }
  });

  if (emptyState) {
    emptyState.style.display = hasData ? 'none' : 'block';
  }
}

function formatMinutesToHuman(minutes) {
  if (Number.isNaN(minutes)) return '—';
  if (minutes < 60) return `${Math.round(minutes)} мин`;
  const hours = Math.floor(minutes / 60);
  const mins = Math.round(minutes % 60);
  if (hours >= 24) {
    const days = Math.floor(hours / 24);
    const restHours = hours % 24;
    return `${days}д ${restHours}ч ${mins}мин`;
  }
  return `${hours}ч ${mins}мин`;
}

// ===== CARD RENDERING =====
function escapeHtml(str) {
  if (str === null || str === undefined) return '';
  const div = document.createElement('div');
  div.textContent = str;
  return div.innerHTML;
}

function formatCoords(lat, lng) {
  const hasLat = lat !== null && lat !== undefined && lat !== '';
  const hasLng = lng !== null && lng !== undefined && lng !== '';
  if (!hasLat || !hasLng) return '';
  return `${lat}, ${lng}`;
}

function renderPickupCard(pickup, options = {}) {
  const { highlight = false } = options;

  const card = document.createElement('article');
  card.id = `pickup_${pickup.id}`;

  const status = pickup.status || 'new';
  const assignedTo = Number(pickup.assigned_to || 0);
  const isInTransit = status === 'in_transit';
  const isAccepted = status === 'accepted';
  const isOwn = (isAccepted || isInTransit) && assignedTo === deliveryPageState.delivererId;

  let cardClass = 'card';
  if (status === 'new') {
    cardClass += ' card-new';
  } else if (isAccepted || isInTransit) {
    cardClass += isOwn ? ' card-own' : ' card-taken';
  } else if (status === 'picked_up' || status === 'delivered') {
    cardClass += ' card-completed';
  }

  if (highlight) {
    cardClass += ' card-just-added';
    setTimeout(() => card.classList.remove('card-just-added'), 2500);
  }

  card.className = cardClass;

  card.dataset.orderId = pickup.order_id || '';
  card.dataset.goodsList = pickup.goods_list || '';
  card.dataset.requestedAt = pickup.requested_at || '';
  card.dataset.acceptTime = pickup.accept_time || '';
  card.dataset.contactName = pickup.contact_name || '';
  card.dataset.contactPhone = pickup.contact_phone || '';
  const displayAddress = pickup.address || formatCoords(pickup.latitude, pickup.longitude);
  card.dataset.address = displayAddress;
  card.dataset.scheduleAcceptDate = pickup.schedule_accept_date || '';
  card.dataset.pickupCity = pickup.pickup_city || '';
  card.dataset.acceptedAt = pickup.accepted_at || '';
  card.dataset.status = status;

  const title = pickup.task_number ? `Задание №${pickup.task_number}` : `Задание #${pickup.id}`;

  const h2 = document.createElement('h2');
  h2.textContent = title;
  card.appendChild(h2);

  const scheduleBadge = document.createElement('div');
  scheduleBadge.className = 'schedule-badge';
  const span = document.createElement('span');
  span.textContent = 'Дата выезда:';
  scheduleBadge.appendChild(span);
  scheduleBadge.appendChild(document.createTextNode(' ' + (pickup.schedule_accept_date || '—')));
  card.appendChild(scheduleBadge);

  const createInfo = (label, value) => {
    const div = document.createElement('div');
    div.className = 'info';
    const strong = document.createElement('strong');
    strong.textContent = label + ':';
    div.appendChild(strong);
    div.appendChild(document.createTextNode(' ' + (value || '—')));
    return div;
  };

  card.appendChild(createInfo('Город забора', pickup.pickup_city));
  card.appendChild(createInfo('Контактное лицо', pickup.contact_name));
  card.appendChild(createInfo('Телефон', pickup.contact_phone));
  card.appendChild(createInfo('Адрес', displayAddress));
  card.appendChild(createInfo('Запрос', pickup.requested_at));
  card.appendChild(createInfo('Приёмка', pickup.accept_time));

  const statusInfo = createInfo('Статус', deriveStatusText(status, isOwn, isInTransit));
  statusInfo.classList.add('pickup-status');
  card.appendChild(statusInfo);

  if (isOwn && pickup.accepted_at) {
    card.appendChild(createInfo('Принято', pickup.accepted_at));
  }

  const actions = document.createElement('div');
  actions.className = 'actions';

  if (pickup.latitude && pickup.longitude) {
    const yurl = `https://yandex.ru/maps/?from=api-maps&ll=${encodeURIComponent(pickup.longitude)}%2C${encodeURIComponent(pickup.latitude)}&mode=routes&rtext=%7E${encodeURIComponent(pickup.latitude)}%2C${encodeURIComponent(pickup.longitude)}&rtt=auto&z=14`;
    const yaLink = document.createElement('a');
    yaLink.className = 'btn yandex';
    yaLink.href = yurl;
    yaLink.target = '_blank';
    yaLink.textContent = 'Яндекс Маршрут';
    actions.appendChild(yaLink);

    const gurl = `https://www.google.com/maps/dir/?api=1&destination=${encodeURIComponent(pickup.latitude)},${encodeURIComponent(pickup.longitude)}&travelmode=driving`;
    const gLink = document.createElement('a');
    gLink.className = 'btn google';
    gLink.href = gurl;
    gLink.target = '_blank';
    gLink.textContent = 'Google Маршрут';
    actions.appendChild(gLink);
  }

  const acceptQuery = new URLSearchParams({
    pickup_id: pickup.id,
    filter: deliveryPageState.statusFilter,
    city: deliveryPageState.cityFilter
  }).toString();

  if (status === 'new') {
    const acceptLink = document.createElement('a');
    acceptLink.className = 'btn confirm';
    acceptLink.href = `accept_task.php?${acceptQuery}`;
    acceptLink.textContent = 'Принять';
    actions.appendChild(acceptLink);
  } else if (isOwn && isInTransit) {
    const hint = document.createElement('div');
    hint.className = 'hint';
    hint.textContent = 'Груз уже в пути и ожидает сдачи на складе.';
    actions.appendChild(hint);
  } else if (isOwn) {
    const rejectQuery = new URLSearchParams({
      pickup_id: pickup.id,
      filter: deliveryPageState.statusFilter,
      city: deliveryPageState.cityFilter
    }).toString();

    const rejectLink = document.createElement('a');
    rejectLink.className = 'btn';
    rejectLink.style.background = '#9ca3af';
    rejectLink.href = `reject_task.php?${rejectQuery}`;
    rejectLink.textContent = 'Отказаться';
    actions.appendChild(rejectLink);

    const scanLink = document.createElement('a');
    scanLink.className = 'btn confirm scan';
    scanLink.dataset.pickupId = pickup.id;
    scanLink.href = 'javascript:void(0)';
    scanLink.textContent = 'Сканировать';
    actions.appendChild(scanLink);
  }

  card.appendChild(actions);

  return card;
}

function deriveStatusText(status, isOwn, isInTransit) {
  if (isOwn && isInTransit) return 'В пути — ожидает сдачи на складе';
  if (isOwn && (status === 'accepted' || status === 'in_transit')) return 'Принято';
  if (status === 'new') return 'Свободно';
  if (status === 'accepted') return 'Занято';
  if (status === 'in_transit') return 'В пути (другой водитель)';
  if (status === 'picked_up' || status === 'delivered') return 'Завершено';
  return 'Статус неизвестен';
}

// ===== SSE STREAM =====
function getMaxPickupId() {
  let maxId = 0;
  document.querySelectorAll('[id^="pickup_"]').forEach(card => {
    const id = Number(card.id.replace('pickup_', ''));
    if (!Number.isNaN(id)) {
      maxId = Math.max(maxId, id);
    }
  });
  return maxId;
}

const throttledHandleIncomingPickups = throttle(handleIncomingPickups, 500);

function initializePickupStream() {
  if (!window.EventSource) {
    console.warn('SSE не поддерживается браузером');
    return;
  }

  const params = new URLSearchParams({ last_id: getMaxPickupId() });
  const source = new EventSource(`/api/deliver_pickup_events.php?${params.toString()}`);

  source.addEventListener('new-pickups', event => {
    if (!event.data) return;
    try {
      const payload = JSON.parse(event.data);
      if (!payload.pickups || !Array.isArray(payload.pickups)) return;
      throttledHandleIncomingPickups(payload.pickups);
    } catch (err) {
      console.error('Ошибка обработки события заявок', err);
    }
  });

  source.onerror = () => {
    source.close();
    setTimeout(initializePickupStream, 5000);
  };
}

function handleIncomingPickups(pickups) {
  const pickupList = document.getElementById('pickup-list');
  if (!pickupList) return;

  const newPickups = [];

  pickups.forEach(pickup => {
    const titleNumber = pickup.task_number ? `№${pickup.task_number}` : `#${pickup.id}`;
    showToast(`Новая заявка ${titleNumber} в городе ${pickup.pickup_city || '—'}`);

    if (deliveryPageState.statusFilter !== 'active') {
      if (!newPickups.length) {
        showToast('Новые заявки доступны во вкладке «Активные».', 'warning');
      }
      return;
    }

    const matchesCity = deliveryPageState.cityFilter === 'all'
      || pickup.pickup_city === deliveryPageState.cityFilter
      || (deliveryPageState.cityFilter === '' && (pickup.pickup_city === '' || pickup.pickup_city === null));

    if (!matchesCity) {
      if (!newPickups.length) {
        showToast('Новая заявка в другом городе. Переключите вкладку города.', 'warning');
      }
      return;
    }

    if (deliveryPageState.loadedPickupIds.has(pickup.id) || document.getElementById(`pickup_${pickup.id}`)) {
      return;
    }

    newPickups.push(pickup);
  });

  if (newPickups.length) {
    appendPickups(newPickups, { prepend: true, highlight: true });
  }
}

function startPickupPolling() {
  setInterval(() => refreshPickupsFromApi('poll'), POLL_INTERVAL_MS);
}

async function refreshPickupsFromApi(source = 'poll') {
  if (deliveryPageState.isRefreshing) return;

  deliveryPageState.isRefreshing = true;

  try {
    const params = new URLSearchParams({
      filter: deliveryPageState.statusFilter,
      city: deliveryPageState.cityFilter,
      limit: deliveryPageState.pageLimit
    });

    const response = await fetch(`/api/deliver_pickups.php?${params.toString()}`);
    const data = await response.json();

    if (!data.success || !Array.isArray(data.pickups)) {
      if (source === 'manual') {
        showToast('Не удалось обновить список заявок', 'warning');
      }
      return;
    }

    mergePickups(data.pickups, source === 'poll');
    deliveryPageState.nextCursor = data.next_cursor ? Number(data.next_cursor) : null;
    deliveryPageState.hasMore = Boolean(data.has_more);
    toggleLoadMoreButton();
  } catch (err) {
    console.error('Ошибка обновления заявок', err);
  } finally {
    deliveryPageState.isRefreshing = false;
  }
}

function mergePickups(pickups, highlightNew = false) {
  const pickupList = document.getElementById('pickup-list');
  if (!pickupList || !Array.isArray(pickups)) return;

  const incomingIds = new Set();
  const fragment = document.createDocumentFragment();

  pickups.forEach(pickup => {
    incomingIds.add(pickup.id);
    const existingCard = document.getElementById(`pickup_${pickup.id}`);
    const newCard = renderPickupCard(pickup, { highlight: highlightNew && !existingCard });

    deliveryPageState.loadedPickupIds.add(pickup.id);

    if (existingCard) {
      existingCard.replaceWith(newCard);
    } else {
      fragment.appendChild(newCard);
    }
  });

  if (fragment.children.length) {
    pickupList.prepend(fragment);
  }

  pickupList.querySelectorAll('article[id^="pickup_"]').forEach(card => {
    const id = Number(card.id.replace('pickup_', ''));
    if (!incomingIds.has(id)) {
      card.remove();
      deliveryPageState.loadedPickupIds.delete(id);
    }
  });
}

function appendPickups(pickups, options = {}) {
  const pickupList = document.getElementById('pickup-list');
  if (!pickupList || !Array.isArray(pickups) || !pickups.length) return;

  const { prepend = false, highlight = false } = options;
  const fragment = document.createDocumentFragment();

  pickups.forEach(pickup => {
    if (deliveryPageState.loadedPickupIds.has(pickup.id)) {
      return;
    }

    const card = renderPickupCard(pickup);
    if (!card) return;

    deliveryPageState.loadedPickupIds.add(pickup.id);
    if (deliveryPageState.nextCursor === null || pickup.id < deliveryPageState.nextCursor) {
      deliveryPageState.nextCursor = pickup.id;
    }
    fragment.appendChild(card);

    if (highlight) {
      setTimeout(() => {
        const insertedCard = document.getElementById(`pickup_${pickup.id}`);
        if (insertedCard) {
          insertedCard.classList.add('card-just-added');
          setTimeout(() => insertedCard.classList.remove('card-just-added'), 2500);
        }
      }, 50);
    }
  });

  if (!fragment.children.length) return;

  const emptyState = pickupList.querySelector('.no-tasks');
  if (emptyState) emptyState.remove();

  if (prepend) {
    pickupList.prepend(fragment);
  } else {
    pickupList.appendChild(fragment);
  }
}

// ===== MODAL WITH CACHING =====
function loadQRCodeLibrary() {
  return new Promise((resolve, reject) => {
    if (window.QRCode) {
      resolve();
      return;
    }

    const script = document.createElement('script');
    script.src = 'https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js';
    script.onload = resolve;
    script.onerror = reject;
    document.head.appendChild(script);
  });
}

async function openOrderModal(orderId, goodsList, requestedAt, acceptTime, contactName, contactPhone, address, scheduleAcceptDate) {
  if (!orderId) return;

  let orderData = deliveryPageState.orderCache.get(orderId);

  if (!orderData) {
    try {
      const response = await fetch(`../get_orders.php?order_id=${orderId}&all=1`);
      const data = await response.json();

      if (!data.success || !data.orders || !data.orders.length) {
        showToast('Не удалось загрузить данные заявки', 'warning');
        return;
      }

      orderData = data.orders[0];
      deliveryPageState.orderCache.set(orderId, orderData);
      clearCacheIfNeeded(deliveryPageState.orderCache);
    } catch (err) {
      console.error('Ошибка загрузки заявки:', err);
      showToast('Ошибка загрузки данных', 'warning');
      return;
    }
  }

  const order = orderData;
  const rec = order.reception || {};
  const boxes = Array.isArray(order.custom_boxes) ? order.custom_boxes : [];
  const contactNameValue = contactName || order.contact_name || '';
  const contactPhoneValue = contactPhone || order.contact_phone || '';
  const addressValue = address || order.address || '';

  const overlay = document.createElement('div');
  overlay.className = 'modal-overlay';

  const modalContent = document.createElement('div');
  modalContent.className = 'modal-content';

  const closeBtn = document.createElement('button');
  closeBtn.className = 'modal-close';
  closeBtn.textContent = '×';
  closeBtn.onclick = () => overlay.remove();
  modalContent.appendChild(closeBtn);

  const h3 = document.createElement('h3');
  h3.textContent = `Заявка №${order.order_id}`;
  modalContent.appendChild(h3);

  const createModalLine = (label, value) => {
    const div = document.createElement('div');
    const strong = document.createElement('strong');
    strong.textContent = label + ':';
    div.appendChild(strong);
    div.appendChild(document.createTextNode(' ' + (value || '—')));
    return div;
  };

  modalContent.appendChild(createModalLine('Контактное лицо', contactNameValue));
  modalContent.appendChild(createModalLine('Телефон', contactPhoneValue));
  modalContent.appendChild(createModalLine('Адрес', addressValue));
  modalContent.appendChild(createModalLine('Список товаров', goodsList || order.goods_list || ''));

  const packagingValue = rec.packaging_type || order.packaging_type || '';
  modalContent.appendChild(createModalLine('Упаковка', packagingValue));

  const standardBoxCount = Number(rec.boxes) > 0 ? Number(rec.boxes) : 0;
  const standardBoxLine = standardBoxCount > 0 ? [`60×40×40 — ${standardBoxCount} шт.`] : [];

  const customBoxLines = boxes
    .map(b => {
      const count = Number(b.box_count) > 0 ? Number(b.box_count) : 0;
      if (!count) return null;
      const length = Number(b.box_length) || 0;
      const width = Number(b.box_width) || 0;
      const height = Number(b.box_height) || 0;
      return `${length}×${width}×${height} — ${count} шт.`;
    })
    .filter(Boolean);

  const totalCustomBoxes = boxes.reduce((sum, b) => sum + (Number(b.box_count) > 0 ? Number(b.box_count) : 0), 0);
  const totalBoxCount = standardBoxCount + totalCustomBoxes;

  const boxLines = [...standardBoxLine, ...customBoxLines];
  const boxText = totalBoxCount > 0
    ? `Всего: ${totalBoxCount} шт.${boxLines.length ? '\n' + boxLines.join('\n') : ''}`
    : '—';

  const sizeDiv = document.createElement('div');
  sizeDiv.innerHTML = '<strong>Размеры:</strong> ' + boxText.replace(/\n/g, '<br>');
  modalContent.appendChild(sizeDiv);

  const scheduleValue = scheduleAcceptDate || (order.schedule ? order.schedule.accept_date : '') || '';
  const scheduleHighlight = document.createElement('div');
  scheduleHighlight.className = 'schedule-highlight';
  scheduleHighlight.innerHTML = `<strong>Дата выезда:</strong> ${scheduleValue || '—'}`;
  modalContent.appendChild(scheduleHighlight);

  modalContent.appendChild(createModalLine('Запрос', requestedAt));
  modalContent.appendChild(createModalLine('Приёмка', acceptTime));

  const qrLabel = document.createElement('div');
  qrLabel.innerHTML = '<strong>QR‑код:</strong>';
  modalContent.appendChild(qrLabel);

  const qrContainer = document.createElement('div');
  qrContainer.id = 'qrContainer';
  modalContent.appendChild(qrContainer);

  overlay.appendChild(modalContent);
  document.body.appendChild(overlay);

  overlay.addEventListener('click', ev => {
    if (!ev.target.closest('.modal-content')) overlay.remove();
  });

  if (order.qr_code) {
    try {
      await loadQRCodeLibrary();
      new QRCode(qrContainer, {
        text: order.qr_code,
        width: 128,
        height: 128
      });
    } catch (err) {
      console.error('Ошибка загрузки QR библиотеки:', err);
      qrContainer.textContent = order.qr_code;
    }
  }
}

// ===== EXPORT =====
window.initDeliverPage = initDeliverPage;
