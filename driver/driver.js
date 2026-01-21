const state = {
  profile: {
    fio: '',
    phone: '',
    car_number: '',
    car_brand: ''
  },
  marketplaces: [],
  cities: [],
  dates: [],
  routes: [],
  allRoutes: [],
  selectedRoutes: new Set(),
  currentMarketplace: '',
  currentCity: '',
  currentDate: '',
  profileCompleted: false,
  routeSearch: '',
  chat: {
    scheduleId: null,
    scheduleIds: [],
    info: {},
    loading: false,
    messages: []
  }
};

const STATUS_OPTIONS = [
  { value: 'В пути', label: 'В пути' },
  { value: 'На складе', label: 'На складе' },
  { value: 'На выгрузке', label: 'На выгрузке' },
  { value: 'Завершено', label: 'Завершено' }
];

const STATUSES_REQUIRING_DETAILS = new Set(['На складе', 'На выгрузке', 'Завершено']);

const profileForm = document.getElementById('driverProfileForm');
const profileFeedback = document.getElementById('profileFeedback');
const marketplaceSelect = document.getElementById('marketplaceSelect');
const citySelect = document.getElementById('citySelect');
const datesList = document.getElementById('datesList');
const routesContainer = document.getElementById('routesContainer');
const confirmBtn = document.getElementById('confirmSelection');
const selectionFeedback = document.getElementById('selectionFeedback');
const assignedList = document.getElementById('assignedRoutes');
const assignedFeedback = document.getElementById('assignedFeedback');
const assignedEmpty = document.getElementById('assignedEmpty');
const routeSearchInput = document.getElementById('routeSearch');
const chatSection = document.getElementById('driverChatSection');
const chatMeta = document.getElementById('driverChatMeta');
const chatControls = document.getElementById('driverChatControls');
const chatScheduleSelect = document.getElementById('driverChatSchedule');
const chatHistory = document.getElementById('driverChatHistory');
const chatError = document.getElementById('driverChatError');
const chatForm = document.getElementById('driverChatForm');
const chatTextarea = document.getElementById('driverChatMessage');
const chatSubmitButton = chatForm ? chatForm.querySelector('button[type="submit"]') : null;

const countFormatter = new Intl.NumberFormat('ru-RU');
const volumeFormatter = new Intl.NumberFormat('ru-RU', {
  minimumFractionDigits: 0,
  maximumFractionDigits: 3
});
const dimensionFormatter = new Intl.NumberFormat('ru-RU', {
  minimumFractionDigits: 0,
  maximumFractionDigits: 2
});

function setAssignedFeedback(message, type = '') {
  if (!assignedFeedback) {
    return;
  }
  assignedFeedback.textContent = message || '';
  assignedFeedback.className = type ? `feedback ${type}` : 'feedback';
}

function clearAssignedFeedback() {
  setAssignedFeedback('', '');
}

function toCityString(value) {
  if (value === null || value === undefined) {
    return '';
  }
  if (typeof value === 'string') {
    return value.trim();
  }
  return String(value).trim();
}

function getIdsStringParts(value) {
  if (Array.isArray(value)) {
    return value
      .map((item) => String(item).trim())
      .filter((item) => Boolean(item));
  }
  if (typeof value !== 'string') {
    return [];
  }
  return value
    .split(',')
    .map((item) => item.trim())
    .filter((item) => Boolean(item));
}

function normalizeIdsKey(value) {
  let parts = [];
  if (Array.isArray(value)) {
    parts = value
      .map((item) => {
        const numeric = Number(item);
        if (Number.isFinite(numeric) && numeric > 0) {
          return String(Math.trunc(numeric));
        }
        if (item !== null && item !== undefined) {
          return String(item).trim();
        }
        return '';
      })
      .filter((item) => Boolean(item));
  } else {
    parts = getIdsStringParts(value);
  }
  if (parts.length === 0) {
    return '';
  }
  const numericParts = parts.map((part) => Number(part));
  if (numericParts.every((item) => Number.isFinite(item))) {
    numericParts.sort((a, b) => a - b);
    return numericParts.map((item) => String(Math.trunc(item))).join(',');
  }
  return parts.sort((a, b) => a.localeCompare(b)).join(',');
}

function formatCountValue(count) {
  const numeric = Number(count);
  if (!Number.isFinite(numeric)) {
    return '0';
  }
  return countFormatter.format(Math.max(0, Math.trunc(numeric)));
}

function formatVolumeValue(volume) {
  const numeric = Number(volume);
  if (!Number.isFinite(numeric)) {
    return '0';
  }
  return volumeFormatter.format(Math.max(0, numeric));
}

function formatDimensionValue(value) {
  const numeric = Number(value);
  if (!Number.isFinite(numeric)) {
    return '';
  }
  return dimensionFormatter.format(Math.max(0, numeric));
}

function normalizePayloadEntry(raw) {
  const source = raw && typeof raw === 'object' ? raw : {};
  const count = Number(source.count ?? 0);
  const volume = Number(source.volume_m3 ?? source.volume ?? 0);
  return {
    count: Number.isFinite(count) ? Math.max(0, Math.trunc(count)) : 0,
    volume: Number.isFinite(volume) ? Math.max(0, volume) : 0
  };
}

function normalizeCustomGroups(raw) {
  if (!raw) {
    return [];
  }
  let groups = [];
  if (Array.isArray(raw)) {
    groups = raw.slice();
  } else if (typeof raw === 'object') {
    groups = Object.values(raw);
  }
  const result = groups
    .map((entry) => {
      if (!entry || typeof entry !== 'object') {
        return null;
      }
      const countValue = Number(entry.count ?? 0);
      const volumeValue = Number(entry.volume_m3 ?? entry.volume ?? 0);
      const lengthValue = Number(entry.length_cm ?? entry.length ?? null);
      const widthValue = Number(entry.width_cm ?? entry.width ?? null);
      const heightValue = Number(entry.height_cm ?? entry.height ?? null);
      const key = typeof entry.key === 'string' ? entry.key : '';
      return {
        key,
        count: Number.isFinite(countValue) ? Math.max(0, Math.trunc(countValue)) : 0,
        volume: Number.isFinite(volumeValue) ? Math.max(0, volumeValue) : 0,
        length: Number.isFinite(lengthValue) ? Math.max(0, lengthValue) : null,
        width: Number.isFinite(widthValue) ? Math.max(0, widthValue) : null,
        height: Number.isFinite(heightValue) ? Math.max(0, heightValue) : null
      };
    })
    .filter((entry) => entry !== null)
    .sort((a, b) => {
      if (b.volume !== a.volume) {
        return b.volume - a.volume;
      }
      return b.count - a.count;
    });
  return result;
}

function parseJSONSafe(value) {
  if (typeof value !== 'string') {
    return value;
  }
  try {
    const parsed = JSON.parse(value);
    return parsed;
  } catch (error) {
    return null;
  }
}

function normalizePayloadBucket(raw) {
  const sourceValue = parseJSONSafe(raw);
  const source = sourceValue && typeof sourceValue === 'object' ? sourceValue : {};
  const standard = normalizePayloadEntry(source.standard);
  const pallets = normalizePayloadEntry(source.pallets);
  const totalVolumeEntry = normalizePayloadEntry(source.total_volume ?? source.totalVolume);
  const customGroups = normalizeCustomGroups(source.custom_groups ?? source.customGroups);

  const customTotals = customGroups.reduce((acc, item) => {
    acc.count += item.count;
    acc.volume += item.volume;
    return acc;
  }, { count: 0, volume: 0 });

  const totalVolume = totalVolumeEntry.volume || standard.volume + pallets.volume + customTotals.volume;
  const fallbackCount = Number.isFinite(totalVolumeEntry.count)
    ? Math.max(0, totalVolumeEntry.count)
    : Math.max(0, standard.count + pallets.count + customTotals.count);
  const hasPalletsTotalField = Object.prototype.hasOwnProperty.call(source, 'pallets_total')
    || Object.prototype.hasOwnProperty.call(source, 'total_pallets')
    || Object.prototype.hasOwnProperty.call(source, 'totalPallets');
  const rawTotalValue = Number(source.pallets_total ?? source.total_pallets ?? source.totalPallets ?? 0);
  let manualTotalValue = Number(source.manual_pallets_total ?? source.manualPalletsTotal ?? 0);
  if (!Number.isFinite(manualTotalValue) || manualTotalValue < 0) {
    manualTotalValue = 0;
  }
  let calculatedTotalValue = Number(source.calculated_pallets_total ?? source.calculatedPalletsTotal ?? 0);
  if (!Number.isFinite(calculatedTotalValue) || calculatedTotalValue < 0) {
    calculatedTotalValue = 0;
  }
  let palletsTotalValue = Number.isFinite(rawTotalValue) ? rawTotalValue : 0;
  if (!hasPalletsTotalField || !Number.isFinite(rawTotalValue) || rawTotalValue < 0) {
    if (manualTotalValue > 0) {
      palletsTotalValue = manualTotalValue;
    } else if (calculatedTotalValue > 0) {
      palletsTotalValue = calculatedTotalValue;
    } else {
      palletsTotalValue = fallbackCount;
    }
  }
  palletsTotalValue = Math.max(0, palletsTotalValue);

  return {
    standard,
    pallets,
    totalVolume: {
      volume: totalVolume
    },
    palletsTotal: palletsTotalValue,
    manualPalletsTotal: manualTotalValue,
    calculatedPalletsTotal: calculatedTotalValue,
    customGroups
  };
}

function clonePayloadEntry(entry) {
  if (!entry || typeof entry !== 'object') {
    return { count: 0, volume: 0 };
  }
  const count = Number(entry.count);
  const volume = Number(entry.volume);
  return {
    count: Number.isFinite(count) ? count : 0,
    volume: Number.isFinite(volume) ? volume : 0
  };
}

function mergePayloadEntry(target, source) {
  if (!target || typeof target !== 'object' || !source || typeof source !== 'object') {
    return;
  }
  const sourceCount = Number(source.count);
  const sourceVolume = Number(source.volume);
  if (Number.isFinite(sourceCount)) {
    target.count += sourceCount;
  }
  if (Number.isFinite(sourceVolume)) {
    target.volume += sourceVolume;
  }
}

function clonePayloadBucket(bucket) {
  if (!bucket || typeof bucket !== 'object') {
    return {
      standard: { count: 0, volume: 0 },
      pallets: { count: 0, volume: 0 },
      totalVolume: { volume: 0 },
      customGroups: [],
      palletsTotal: 0,
      manualPalletsTotal: 0,
      calculatedPalletsTotal: 0
    };
  }
  return {
    standard: clonePayloadEntry(bucket.standard),
    pallets: clonePayloadEntry(bucket.pallets),
    totalVolume: { volume: Number(bucket.totalVolume?.volume) || 0 },
    customGroups: Array.isArray(bucket.customGroups) ? bucket.customGroups.slice() : [],
    palletsTotal: Number(bucket.palletsTotal) || 0,
    manualPalletsTotal: Number(bucket.manualPalletsTotal) || 0,
    calculatedPalletsTotal: Number(bucket.calculatedPalletsTotal) || 0
  };
}

function mergePayloadBuckets(target, source) {
  if (!target || !source) {
    return;
  }
  mergePayloadEntry(target.standard, source.standard);
  mergePayloadEntry(target.pallets, source.pallets);
  target.totalVolume.volume += Number(source.totalVolume?.volume) || 0;
  const sourcePalletsTotal = Number(source.palletsTotal);
  if (Number.isFinite(sourcePalletsTotal)) {
    target.palletsTotal += sourcePalletsTotal;
  }
  const sourceManualTotal = Number(source.manualPalletsTotal);
  if (Number.isFinite(sourceManualTotal)) {
    target.manualPalletsTotal += sourceManualTotal;
  }
  const sourceCalculatedTotal = Number(source.calculatedPalletsTotal);
  if (Number.isFinite(sourceCalculatedTotal)) {
    target.calculatedPalletsTotal += sourceCalculatedTotal;
  }
  if (Array.isArray(source.customGroups) && source.customGroups.length > 0) {
    target.customGroups.push(...source.customGroups);
  }
}

function normalizeCityBreakdown(...candidates) {
  const cityMap = new Map();

  const appendEntry = (rawName, bucketSource) => {
    const bucket = normalizePayloadBucket(bucketSource);
    const parsedBucket = clonePayloadBucket(bucket);
    const baseName = toCityString(rawName) || 'Без города';
    const key = baseName.toLocaleLowerCase('ru');

    if (!cityMap.has(key)) {
      cityMap.set(key, {
        name: baseName,
        bucket: parsedBucket
      });
      return;
    }

    const existing = cityMap.get(key);
    if (!existing.name || existing.name === 'Без города') {
      existing.name = baseName;
    }
    mergePayloadBuckets(existing.bucket, parsedBucket);
  };

  for (const candidate of candidates) {
    if (!candidate) {
      continue;
    }
    const value = parseJSONSafe(candidate);
    if (!value) {
      continue;
    }
    if (Array.isArray(value)) {
      value.forEach((item) => {
        if (!item || typeof item !== 'object') {
          return;
        }
        const cityName = item.city ?? item.name ?? item.city_name ?? '';
        const bucketSource = item.bucket ?? item.data ?? item.summary ?? item;
        appendEntry(cityName, bucketSource);
      });
      continue;
    }
    if (typeof value === 'object') {
      Object.entries(value).forEach(([cityName, bucketSource]) => {
        appendEntry(cityName, bucketSource);
      });
    }
  }

  const entries = Array.from(cityMap.values());
  entries.sort((a, b) => a.name.localeCompare(b.name, 'ru', { sensitivity: 'base' }));
  return entries;
}

function normalizePayloadSummary(payloadSummary, cityBreakdown) {
  const parsedSummary = parseJSONSafe(payloadSummary);
  const summarySource = (parsedSummary && typeof parsedSummary === 'object') ? parsedSummary : payloadSummary;
  const bucket = normalizePayloadBucket(summarySource);
  const cities = normalizeCityBreakdown(
    summarySource && typeof summarySource === 'object' ? summarySource.city_breakdown : null,
    cityBreakdown
  );
  return {
    ...bucket,
    cityBreakdown: cities
  };
}

function getCustomTotals(customGroups) {
  if (!Array.isArray(customGroups) || customGroups.length === 0) {
    return { count: 0 };
  }
  const totalCount = customGroups.reduce((acc, item) => {
    const countValue = Number(item?.count);
    if (Number.isFinite(countValue)) {
      return acc + Math.max(0, Math.trunc(countValue));
    }
    return acc;
  }, 0);
  return { count: totalCount };
}

function createPayloadLine(label, value, { lineClassName } = {}) {
  const line = document.createElement('span');
  line.className = lineClassName || 'assigned-pallets-line';
  let countValue = value;
  if (value && typeof value === 'object') {
    countValue = value.count;
  }
  const countText = formatCountValue(countValue ?? 0);
  const labelText = label || 'Паллеты';
  line.textContent = `${labelText}: ${countText} шт`;
  return line;
}

function createSummaryLines(bucket, options = {}) {
  const { lineClassName, totalClassName, compact } = options;
  const container = document.createElement('div');
  container.className = 'assigned-pallets-lines';
  if (compact) {
    container.classList.add('assigned-pallets-lines-compact');
  }
  container.append(createPayloadLine('Паллеты', bucket.palletsTotal, { lineClassName }));
  if (Number.isFinite(bucket.pallets?.count) && bucket.pallets.count > 0) {
    container.append(createPayloadLine('Готовые паллеты', bucket.pallets.count, { lineClassName }));
  }
  container.append(createPayloadLine('Стандартные короба', bucket.standard?.count ?? 0, { lineClassName }));
  const customTotals = getCustomTotals(bucket.customGroups);
  container.append(createPayloadLine('Нестандартные места', customTotals.count, { lineClassName }));
  const totalLine = document.createElement('span');
  totalLine.className = totalClassName || 'assigned-pallets-total';
  totalLine.textContent = `Всего паллет: ${formatCountValue(bucket.palletsTotal ?? 0)} шт`;
  container.append(totalLine);
  return container;
}

function formatCustomGroupDimensions(group) {
  const parts = [group.length, group.width, group.height]
    .map((value) => (Number.isFinite(value) ? formatDimensionValue(value) : ''))
    .filter((value) => Boolean(value));
  if (parts.length === 3) {
    return parts.join(' × ');
  }
  if (typeof group.key === 'string' && group.key) {
    return group.key.replace(/x/gi, '×');
  }
  return '';
}

function createCustomGroupsList(groups, { title = 'Группы собственных коробов', compact = false } = {}) {
  if (!Array.isArray(groups) || groups.length === 0) {
    return null;
  }
  const meaningfulGroups = groups.filter((group) => Number.isFinite(group?.count) && group.count > 0);
  if (meaningfulGroups.length === 0) {
    return null;
  }
  const container = document.createElement('div');
  container.className = 'assigned-custom-groups';
  if (title) {
    const heading = document.createElement('div');
    heading.className = 'assigned-custom-groups-title';
    heading.textContent = title;
    container.append(heading);
  }
  const list = document.createElement('ul');
  list.className = 'assigned-custom-groups-list';
  if (compact) {
    list.classList.add('assigned-custom-groups-list-compact');
  }
  meaningfulGroups.forEach((group) => {
    const item = document.createElement('li');
    item.className = 'assigned-custom-groups-item';
    const dimensions = formatCustomGroupDimensions(group);
    const label = dimensions ? `${dimensions} см` : 'Размеры не указаны';
    item.textContent = `Нестандартные места ${label}: ${formatCountValue(group.count)} шт`;
    list.append(item);
  });
  container.append(list);
  return container;
}

function createCityVolumeList(cityBreakdown) {
  if (!Array.isArray(cityBreakdown) || cityBreakdown.length === 0) {
    return null;
  }

  const entries = cityBreakdown.map(({ name, bucket }) => {
    const volumeValue = bucket && bucket.totalVolume ? Number(bucket.totalVolume.volume) : null;
    const volume = Number.isFinite(volumeValue) ? Math.max(0, volumeValue) : null;
    return {
      name: toCityString(name) || 'Без города',
      volume
    };
  });

  if (entries.length === 0) {
    return null;
  }

  const container = document.createElement('div');
  container.className = 'assigned-city-volume';

  const title = document.createElement('div');
  title.className = 'assigned-city-volume-title';
  title.textContent = 'Города отправления';
  container.append(title);

  const list = document.createElement('div');
  list.className = 'assigned-city-volume-list';

  entries.forEach(({ name, volume }) => {
    const line = document.createElement('div');
    line.className = 'assigned-city-volume-line';

    const nameElement = document.createElement('span');
    nameElement.className = 'assigned-city-volume-name';
    nameElement.textContent = name;

    const volumeElement = document.createElement('span');
    volumeElement.className = 'assigned-city-volume-value';
    volumeElement.textContent = volume === null
      ? '—'
      : `${formatVolumeValue(volume)} м³`;

    line.append(nameElement, volumeElement);
    list.append(line);
  });

  container.append(list);

  return container;
}

function createAssignedPayloadBlock(summary) {
  if (!summary) {
    return null;
  }

  const wrapper = document.createElement('div');
  wrapper.className = 'assigned-pallets-block';

  const lines = createSummaryLines(summary);
  wrapper.append(lines);

  const cityVolumeList = createCityVolumeList(summary.cityBreakdown);
  if (cityVolumeList) {
    wrapper.append(cityVolumeList);
  }

  return wrapper;
}

function findAssignedCardByIds(idsString) {
  const parts = getIdsStringParts(idsString);
  if (parts.length === 0) {
    return null;
  }
  const normalizedKey = parts.join(',');
  const cards = assignedList.querySelectorAll('.assigned-card');
  for (const card of cards) {
    const rawIds = card.dataset.ids || '';
    if (rawIds === normalizedKey) {
      return card;
    }
  }
  const targetSet = new Set(parts);
  for (const card of cards) {
    const candidateParts = getIdsStringParts(card.dataset.ids || '');
    if (candidateParts.length !== parts.length) {
      continue;
    }
    const candidateSet = new Set(candidateParts);
    if (candidateSet.size !== targetSet.size) {
      continue;
    }
    let matches = true;
    for (const id of targetSet) {
      if (!candidateSet.has(id)) {
        matches = false;
        break;
      }
    }
    if (matches) {
      return card;
    }
  }
  return null;
}

function updateStatusButtonsHighlight(container, activeStatus) {
  if (!container) {
    return;
  }
  const normalizedStatus = toCityString(activeStatus);
  const buttons = container.querySelectorAll('button[data-status]');
  buttons.forEach((button) => {
    const buttonStatus = toCityString(button.dataset.status || '');
    const isActive = normalizedStatus && buttonStatus === normalizedStatus;
    button.classList.toggle('status-action-active', Boolean(isActive));
    button.setAttribute('aria-pressed', isActive ? 'true' : 'false');
  });
}

function applyCardStatusState(card, status) {
  if (!card) {
    return;
  }
  const normalizedStatus = toCityString(status);
  card.dataset.status = normalizedStatus;
  const statusLabel = card.querySelector('[data-role="assigned-status"]');
  if (statusLabel) {
    const datasetLabel = card.dataset.statusLabel || '';
    const datasetCountRaw = card.dataset.statusCount;
    const displayLabel = datasetLabel || normalizedStatus;
    let displayCount = Number(datasetCountRaw);
    if (!Number.isFinite(displayCount) || displayCount <= 0) {
      if (datasetLabel && datasetLabel.includes(',')) {
        displayCount = datasetLabel.split(',').length;
      } else {
        displayCount = displayLabel ? 1 : 0;
      }
    }
    if (displayLabel) {
      const prefix = displayCount > 1 ? 'Статусы: ' : 'Статус: ';
      statusLabel.textContent = `${prefix}${displayLabel}`;
      statusLabel.style.display = 'block';
    } else {
      statusLabel.textContent = '';
      statusLabel.style.display = 'none';
    }
  }
  updateStatusButtonsHighlight(card.querySelector('.assigned-status-buttons'), normalizedStatus);
}

function updateAssignedCardHighlight(idsString, status) {
  const card = findAssignedCardByIds(idsString);
  if (!card) {
    return;
  }
  const normalizedStatus = toCityString(status);
  if (normalizedStatus) {
    card.dataset.statusLabel = normalizedStatus;
    card.dataset.statusCount = '1';
  } else {
    card.dataset.statusLabel = '';
    card.dataset.statusCount = '0';
  }
  applyCardStatusState(card, normalizedStatus);
}

function normalizeCityOption(item) {
  if (!item) {
    return null;
  }
  if (typeof item === 'string') {
    const value = toCityString(item);
    if (!value) {
      return null;
    }
    return { value, label: value };
  }
  if (typeof item === 'object') {
    const value = toCityString(item.value ?? item.raw_city ?? item.city ?? '');
    if (!value) {
      return null;
    }
    let label = toCityString(item.label ?? item.city_name ?? item.name ?? '');
    if (!label) {
      label = value;
    }
    return { value, label };
  }
  return null;
}

function normalizeMarketplaceOption(item) {
  if (!item) {
    return null;
  }
  if (typeof item === 'string') {
    const value = toCityString(item);
    if (!value) {
      return null;
    }
    return { value, label: value };
  }
  if (typeof item === 'object') {
    const value = toCityString(
      item.value ?? item.id ?? item.marketplace ?? item.name ?? ''
    );
    if (!value) {
      return null;
    }
    let label = toCityString(
      item.label ?? item.title ?? item.name ?? item.marketplace ?? ''
    );
    if (!label) {
      label = value;
    }
    return { value, label };
  }
  return null;
}

function isCityAvailable(value) {
  const cityValue = toCityString(value);
  if (!cityValue) {
    return false;
  }
  return state.cities.some((city) => city.value === cityValue);
}

function formatDate(dateString) {
  if (!dateString || typeof dateString !== 'string') {
    return '';
  }
  const parts = dateString.split('-');
  if (parts.length !== 3) {
    return dateString;
  }
  const [year, month, day] = parts;
  if (!year || !month || !day) {
    return dateString;
  }
  return `${day.padStart(2, '0')}.${month.padStart(2, '0')}.${year}`;
}

const assignmentDateFormatter = new Intl.DateTimeFormat('ru-RU', {
  weekday: 'short',
  day: '2-digit',
  month: '2-digit',
  year: 'numeric'
});

function formatAssignmentDate(dateInput) {
  if (dateInput === null || dateInput === undefined) {
    return '';
  }

  let date;
  if (dateInput instanceof Date) {
    date = dateInput;
  } else if (typeof dateInput === 'number') {
    date = new Date(dateInput);
  } else if (typeof dateInput === 'string') {
    const trimmed = dateInput.trim();
    if (!trimmed) {
      return '';
    }
    date = new Date(trimmed);
    if (Number.isNaN(date.getTime())) {
      date = new Date(trimmed.replace(' ', 'T'));
    }
    if (Number.isNaN(date.getTime())) {
      const match = trimmed.match(/^(\d{4})-(\d{2})-(\d{2})$/);
      if (match) {
        const [, year, month, day] = match;
        date = new Date(Number(year), Number(month) - 1, Number(day));
      }
    }
  }

  if (!(date instanceof Date) || Number.isNaN(date.getTime())) {
    return '';
  }

  const parts = assignmentDateFormatter.formatToParts(date);
  const weekdayPart = parts.find((part) => part.type === 'weekday')?.value || '';
  const dayPart = parts.find((part) => part.type === 'day')?.value || '';
  const monthPart = parts.find((part) => part.type === 'month')?.value || '';
  const yearPart = parts.find((part) => part.type === 'year')?.value || '';

  const normalizedWeekday = weekdayPart
    ? weekdayPart.replace(/\.$/, '').trim()
    : '';
  const formattedWeekday = normalizedWeekday
    ? `${normalizedWeekday.charAt(0).toLocaleUpperCase('ru-RU')}${normalizedWeekday.slice(1)}`
    : '';
  const formattedDate = dayPart && monthPart && yearPart
    ? `${dayPart}.${monthPart}.${yearPart}`
    : '';

  return [formattedWeekday, formattedDate].filter(Boolean).join(' ');
}

function formatDriverStatusTime(value) {
  if (value === null || value === undefined) {
    return '';
  }

  let date;
  if (value instanceof Date) {
    date = value;
  } else if (typeof value === 'number') {
    date = new Date(value);
  } else if (typeof value === 'string') {
    const trimmed = value.trim();
    if (!trimmed) {
      return '';
    }
    date = new Date(trimmed.replace(' ', 'T'));
    if (Number.isNaN(date.getTime())) {
      return '';
    }
  } else {
    return '';
  }

  if (!(date instanceof Date) || Number.isNaN(date.getTime())) {
    return '';
  }

  const day = String(date.getDate()).padStart(2, '0');
  const month = String(date.getMonth() + 1).padStart(2, '0');
  const year = date.getFullYear();
  const hours = String(date.getHours()).padStart(2, '0');
  const minutes = String(date.getMinutes()).padStart(2, '0');

  return `${day}.${month}.${year} ${hours}:${minutes}`;
}

function parseScheduleIds(value) {
  if (Array.isArray(value)) {
    return value
      .map((item) => Number(item))
      .filter((item) => Number.isInteger(item) && item > 0);
  }
  if (typeof value !== 'string') {
    return [];
  }
  return value
    .split(',')
    .map((item) => Number(item.trim()))
    .filter((item) => Number.isInteger(item) && item > 0);
}

async function fetchJSON(url, options = {}) {
  const response = await fetch(url, {
    credentials: 'same-origin',
    headers: {
      'Content-Type': 'application/json',
      ...(options.headers || {})
    },
    ...options
  });
  const text = await response.text();
  let data;
  try {
    data = text ? JSON.parse(text) : {};
  } catch (error) {
    throw new Error('Не удалось обработать ответ сервера.');
  }
  if (!response.ok || data.success === false) {
    const message = data?.message || `Ошибка ${response.status}`;
    throw new Error(message);
  }
  return data;
}

function setChatFormEnabled(enabled) {
  if (chatTextarea) {
    chatTextarea.disabled = !enabled;
  }
  if (chatSubmitButton) {
    chatSubmitButton.disabled = !enabled;
  }
}

function renderDriverChatPlaceholder(text) {
  if (!chatHistory) {
    return;
  }
  chatHistory.classList.remove('loading');
  chatHistory.classList.add('empty');
  chatHistory.innerHTML = '';
  const placeholder = document.createElement('div');
  placeholder.className = 'driver-chat-placeholder';
  placeholder.textContent = text;
  chatHistory.append(placeholder);
}

function resetDriverChat() {
  state.chat = {
    scheduleId: null,
    scheduleIds: [],
    info: {},
    loading: false,
    messages: []
  };
  clearAssignedFeedback();
  if (chatControls) {
    chatControls.style.display = 'none';
  }
  if (chatScheduleSelect) {
    chatScheduleSelect.innerHTML = '';
  }
  renderDriverChatPlaceholder('Выберите рейс, чтобы просмотреть переписку.');
  if (chatMeta) {
    chatMeta.textContent = 'Выберите рейс, чтобы начать переписку.';
  }
  if (chatError) {
    chatError.textContent = '';
  }
  if (chatTextarea) {
    chatTextarea.value = '';
  }
  setChatFormEnabled(false);
}

function populateChatScheduleOptions(scheduleIds, selectedId) {
  if (!chatScheduleSelect || !chatControls) {
    return;
  }
  if (!Array.isArray(scheduleIds) || scheduleIds.length <= 1) {
    chatControls.style.display = 'none';
    chatScheduleSelect.innerHTML = '';
    return;
  }
  chatControls.style.display = 'flex';
  chatScheduleSelect.innerHTML = '';
  scheduleIds.forEach((id) => {
    const option = document.createElement('option');
    option.value = String(id);
    option.textContent = `Рейс №${id}`;
    chatScheduleSelect.append(option);
  });
  chatScheduleSelect.value = String(selectedId);
}

function updateDriverChatHeader(info = {}) {
  if (!chatMeta) {
    return;
  }
  const parts = [];
  if (info.title) {
    parts.push(info.title);
  } else {
    const labelParts = [];
    if (info.date) {
      const formatted = formatAssignmentDate(info.date) || info.date;
      if (formatted) {
        labelParts.push(formatted);
      }
    }
    if (info.cities) {
      labelParts.push(info.cities);
    }
    if (info.marketplace) {
      labelParts.push(info.marketplace);
    }
    if (info.warehouses) {
      labelParts.push(info.warehouses);
    }
    if (labelParts.length) {
      parts.push(labelParts.join(' · '));
    }
  }
  if (info.status) {
    parts.push(`Статус: ${info.status}`);
  }
  chatMeta.textContent = parts.filter(Boolean).join(' · ') || 'Выберите рейс, чтобы начать переписку.';
}

function updateDriverChatMetaFromSchedule(schedule) {
  if (!chatMeta) {
    return;
  }
  if (!schedule || !schedule.id) {
    chatMeta.textContent = 'Выберите рейс, чтобы начать переписку.';
    return;
  }
  const parts = [`Рейс №${schedule.id}`];
  if (schedule.date) {
    const formattedDate = formatAssignmentDate(schedule.date) || schedule.date;
    if (formattedDate) {
      parts.push(formattedDate);
    }
  }
  if (schedule.marketplace) {
    parts.push(schedule.marketplace);
  }
  if (schedule.warehouses) {
    parts.push(schedule.warehouses);
  }
  if (schedule.status) {
    parts.push(`Статус: ${schedule.status}`);
  }
  chatMeta.textContent = parts.filter(Boolean).join(' · ');
}

function renderDriverChatMessages(messages) {
  if (!chatHistory) {
    return;
  }
  chatHistory.classList.remove('loading');
  if (!Array.isArray(messages) || messages.length === 0) {
    const text = Number.isInteger(state.chat.scheduleId) && state.chat.scheduleId > 0
      ? 'Сообщений пока нет. Вы можете написать администратору.'
      : 'Выберите рейс, чтобы просмотреть переписку.';
    renderDriverChatPlaceholder(text);
    return;
  }
  chatHistory.classList.remove('empty');
  chatHistory.innerHTML = '';
  messages.forEach((item) => {
    const bubble = document.createElement('div');
    bubble.className = `driver-chat-message ${(item.sender_role === 'driver') ? 'driver' : 'admin'}`;
    const text = document.createElement('p');
    text.textContent = typeof item.message === 'string' ? item.message : '';
    bubble.append(text);
    const createdAtIso = typeof item.created_at_iso === 'string' ? item.created_at_iso : '';
    const createdAt = typeof item.created_at === 'string' ? item.created_at : createdAtIso;
    if (createdAt) {
      const time = document.createElement('time');
      time.dateTime = createdAtIso || createdAt;
      const formatted = formatDriverStatusTime(createdAtIso || createdAt) || createdAt;
      time.textContent = formatted;
      bubble.append(time);
    }
    chatHistory.append(bubble);
  });
  chatHistory.scrollTop = chatHistory.scrollHeight;
}

async function loadDriverChatMessages(scheduleId) {
  if (!Number.isInteger(scheduleId) || scheduleId <= 0) {
    return;
  }
  if (chatHistory) {
    chatHistory.classList.add('loading');
    chatHistory.classList.remove('empty');
    chatHistory.innerHTML = '';
  }
  if (chatError) {
    chatError.textContent = '';
  }
  setChatFormEnabled(false);
  state.chat.loading = true;
  try {
    const data = await fetchJSON(`api/post_message.php?schedule_id=${scheduleId}`);
    const messages = Array.isArray(data.messages) ? data.messages : [];
    state.chat.messages = messages;
    state.chat.scheduleId = scheduleId;
    renderDriverChatMessages(messages);
    setChatFormEnabled(true);
    if (chatTextarea) {
      chatTextarea.value = '';
    }
    if (data.schedule) {
      updateDriverChatMetaFromSchedule(data.schedule);
      state.chat.info = { ...state.chat.info, schedule: data.schedule };
    }
  } catch (error) {
    renderDriverChatPlaceholder('Не удалось загрузить переписку.');
    if (chatError) {
      chatError.textContent = error.message;
    }
  } finally {
    state.chat.loading = false;
    setChatFormEnabled(true);
  }
}

function openDriverChat(scheduleIds, info = {}) {
  const ids = Array.isArray(scheduleIds)
    ? scheduleIds.map((id) => Number(id)).filter((id) => Number.isInteger(id) && id > 0)
    : [];
  if (ids.length === 0) {
    if (chatError) {
      chatError.textContent = 'Не удалось определить рейс для переписки.';
    }
    return;
  }
  clearAssignedFeedback();
  state.chat.scheduleIds = ids;
  state.chat.scheduleId = ids[0];
  state.chat.messages = [];
  state.chat.info = info || {};
  if (chatError) {
    chatError.textContent = '';
  }
  updateDriverChatHeader(info);
  populateChatScheduleOptions(ids, ids[0]);
  if (chatHistory) {
    chatHistory.classList.add('loading');
    chatHistory.classList.remove('empty');
    chatHistory.innerHTML = '';
  }
  setChatFormEnabled(false);
  if (chatSection && typeof chatSection.scrollIntoView === 'function') {
    chatSection.scrollIntoView({ behavior: 'smooth', block: 'start' });
  }
  loadDriverChatMessages(ids[0]);
}

function showProfile(profile) {
  state.profile = { ...state.profile, ...profile };
  profileForm.fio.value = state.profile.fio || '';
  profileForm.phone.value = state.profile.phone || '';
  profileForm.car_brand.value = state.profile.car_brand || '';
  profileForm.car_number.value = state.profile.car_number || '';
}

function showCities(cities) {
  const normalized = Array.isArray(cities)
    ? cities.map(normalizeCityOption).filter(Boolean)
    : [];
  state.cities = normalized;
  citySelect.innerHTML = '<option value="">Выберите город</option>';
  state.cities.forEach((city) => {
    const option = document.createElement('option');
    option.value = city.value;
    option.textContent = city.label;
    citySelect.append(option);
  });
  if (state.currentCity && !isCityAvailable(state.currentCity)) {
    state.currentCity = '';
  }
  if (state.currentCity) {
    citySelect.value = state.currentCity;
  }
}

function showMarketplaces(marketplaces) {
  const normalized = Array.isArray(marketplaces)
    ? marketplaces.map(normalizeMarketplaceOption).filter(Boolean)
    : [];
  state.marketplaces = normalized;
  marketplaceSelect.innerHTML = '<option value="">Все маркетплейсы</option>';
  state.marketplaces.forEach((marketplace) => {
    const option = document.createElement('option');
    option.value = marketplace.value;
    option.textContent = marketplace.label;
    marketplaceSelect.append(option);
  });
  const hasCurrent = state.currentMarketplace
    && state.marketplaces.some((marketplace) => marketplace.value === state.currentMarketplace);
  if (!hasCurrent) {
    state.currentMarketplace = '';
  }
  marketplaceSelect.value = state.currentMarketplace || '';
}

function showDates(dates) {
  state.dates = Array.isArray(dates) ? dates : [];
  datesList.innerHTML = '';
  if (state.dates.length === 0) {
    const empty = document.createElement('div');
    empty.className = 'empty-state';
    empty.textContent = 'На выбранный город пока нет отправлений.';
    datesList.appendChild(empty);
    return;
  }
  state.dates.forEach((date) => {
    const li = document.createElement('li');
    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'pill-button';
    button.dataset.date = date;
    button.textContent = formatDate(date);
    if (date === state.currentDate) {
      button.classList.add('active');
    }
    li.appendChild(button);
    datesList.appendChild(li);
  });
}

function getFilteredRoutes() {
  const query = state.routeSearch.trim().toLowerCase();
  if (!query) {
    return state.allRoutes.slice();
  }
  return state.allRoutes.filter((route) => {
    const haystacks = [
      route.destination,
      route.warehouses,
      route.status,
      route.marketplace,
      route.route_departure_date,
      route.segment_departure_date,
      route.route_id,
      route.segment_offset_days,
      ...(Array.isArray(route.cities)
        ? route.cities.map((city) => {
          if (city && typeof city === 'object') {
            const raw = city.name ?? city.city ?? city.title ?? city.value ?? city.label ?? city.text ?? '';
            return toCityString(raw);
          }
          return toCityString(city);
        })
        : []),
      ...(Array.isArray(route.warehouse_list)
        ? route.warehouse_list.map((value) => toCityString(value))
        : []),
      ...(Array.isArray(route.marketplace_list)
        ? route.marketplace_list.map((value) => toCityString(value))
        : []),
      ...(Array.isArray(route.status_list)
        ? route.status_list.map((value) => toCityString(value))
        : []),
    ]
      .map((value) => {
        if (value === null || value === undefined) {
          return '';
        }
        return String(value).toLowerCase();
      });
    return haystacks.some((value) => value.includes(query));
  });
}

function renderRoutes(routes) {
  if (Array.isArray(routes)) {
    state.allRoutes = Array.isArray(routes) ? routes.slice() : [];
    state.selectedRoutes = new Set(
      state.allRoutes
        .filter((route) => route && route.selected)
        .map((route) => String(route.id))
    );
  }

  routesContainer.innerHTML = '';
  const filteredRoutes = getFilteredRoutes();
  state.routes = filteredRoutes;

  if (state.allRoutes.length === 0) {
    const empty = document.createElement('div');
    empty.className = 'empty-state';
    empty.textContent = 'На выбранную дату отправлений нет.';
    routesContainer.append(empty);
    updateConfirmState();
    return;
  }

  if (filteredRoutes.length === 0) {
    const empty = document.createElement('div');
    empty.className = 'empty-state';
    empty.textContent = 'Подходящих рейсов не найдено. Измените параметры поиска.';
    routesContainer.append(empty);
    updateConfirmState();
    return;
  }

  const list = document.createElement('div');
  list.className = 'routes-list';

  filteredRoutes.forEach((route) => {
    const card = document.createElement('div');
    card.className = 'route-item';

    const header = document.createElement('div');
    header.className = 'route-header';
    const title = document.createElement('div');
    title.className = 'route-warehouses';
    const headerParts = [];
    if (route.warehouses) headerParts.push(route.warehouses);
    if (route.marketplace) headerParts.push(route.marketplace);
    const departureSource = route.segment_departure_date || route.route_departure_date || route.departure_date || '';
    const departureDate = formatDriverDate(departureSource);
    if (departureDate) {
      headerParts.push(`Выезд ${departureDate}`);
    }
    if (Number.isFinite(route.segment_offset_days)) {
      const offset = route.segment_offset_days;
      headerParts.push(`Смещение ${offset > 0 ? '+' : ''}${offset} дн.`);
    }
    title.textContent = headerParts.filter(Boolean).join(' • ') || 'Не указано';
    const status = document.createElement('span');
    status.className = 'status-tag';
    status.textContent = route.status || '—';
    header.append(title, status);

    const footer = document.createElement('div');
    footer.className = 'route-footer';
    const checkboxWrap = document.createElement('label');
    checkboxWrap.className = 'route-checkbox';

    const checkbox = document.createElement('input');
    checkbox.type = 'checkbox';
    checkbox.value = route.id;
    checkbox.checked = state.selectedRoutes.has(String(route.id));
    checkbox.disabled = route.locked;
    checkbox.setAttribute('aria-label', `Рейс ${route.warehouses}`);

    checkboxWrap.append(checkbox, document.createTextNode('Выбрать')); 
    footer.appendChild(checkboxWrap);

    if (route.locked) {
      const lockLabel = document.createElement('span');
      lockLabel.className = 'route-locked';
      lockLabel.innerHTML = '<i class="fa-solid fa-lock"></i> Занято другим водителем';
      footer.appendChild(lockLabel);
    }

    card.append(header, footer);
    list.append(card);
  });

  routesContainer.append(list);
  updateConfirmState();
}

function updateAssignedRoutes(routes) {
  clearAssignedFeedback();
  assignedList.innerHTML = '';
  if (!Array.isArray(routes) || routes.length === 0) {
    assignedEmpty.style.display = 'block';
    return;
  }
  assignedEmpty.style.display = 'none';
  const activeScheduleIds = new Set();
  routes.forEach((route, index) => {
    const card = document.createElement('div');
    card.className = 'assigned-card';
    const title = document.createElement('strong');
    const formattedDate = formatAssignmentDate(route.dt);
    const rawCities = Array.isArray(route.cities) ? route.cities : [];
    const cityNames = [];
    const seenCities = new Set();
    rawCities.forEach((city) => {
      let cityLabel = '';
      if (city && typeof city === 'object') {
        cityLabel = toCityString(city.name ?? city.city ?? city.title ?? city.value ?? city.label ?? '');
        if (!cityLabel && typeof city.text === 'string') {
          cityLabel = toCityString(city.text);
        }
      } else {
        cityLabel = toCityString(city);
      }
      const normalizedCity = cityLabel
        .replace(/\s+/g, ' ')
        .trim();
      if (!normalizedCity) {
        return;
      }
      const key = normalizedCity.toLowerCase();
      if (seenCities.has(key)) {
        return;
      }
      seenCities.add(key);
      cityNames.push(normalizedCity);
    });
    const citySummary = cityNames.join(', ');

    const marketplaceSource = Array.isArray(route.marketplace_list)
      ? route.marketplace_list.map((item) => toCityString(item)).filter((value) => Boolean(value))
      : [];
    const dedupedMarketplaces = [];
    const seenMarketplaces = new Set();
    [...marketplaceSource, toCityString(route.marketplace || '')]
      .forEach((marketplace) => {
        const normalizedMarketplace = typeof marketplace === 'string'
          ? marketplace
            .replace(/\s*,\s*/g, ', ')
            .replace(/\s*;\s*/g, '; ')
            .replace(/\s+/g, ' ')
            .trim()
          : '';
        if (!normalizedMarketplace) {
          return;
        }
        const key = normalizedMarketplace.toLowerCase();
        if (seenMarketplaces.has(key)) {
          return;
        }
        seenMarketplaces.add(key);
        dedupedMarketplaces.push(normalizedMarketplace);
      });
    const marketplaceSummary = dedupedMarketplaces.join(', ');

    const warehouseList = Array.isArray(route.warehouse_list)
      ? route.warehouse_list
          .map((item) => toCityString(item))
          .filter((value) => Boolean(value))
      : [];
    const dedupedWarehouses = [];
    const seenWarehouses = new Set();
    warehouseList.forEach((warehouse) => {
      const normalizedWarehouse = warehouse
        .replace(/\s*,\s*/g, ', ')
        .replace(/\s*;\s*/g, '; ')
        .replace(/\s+/g, ' ')
        .trim();
      if (!normalizedWarehouse) {
        return;
      }
      const key = normalizedWarehouse.toLowerCase();
      if (seenWarehouses.has(key)) {
        return;
      }
      seenWarehouses.add(key);
      dedupedWarehouses.push(normalizedWarehouse);
    });

    const fallbackWarehouse = toCityString(route.warehouses || route.destination || '');
    const warehouseSummary = dedupedWarehouses.length > 0
      ? dedupedWarehouses.join(', ')
      : fallbackWarehouse;

    const headerParts = [];
    if (formattedDate) {
      headerParts.push(formattedDate);
    }
    if (citySummary) {
      headerParts.push(citySummary);
    } else if (!formattedDate && (marketplaceSummary || warehouseSummary)) {
      headerParts.push(marketplaceSummary || warehouseSummary);
    }
    title.textContent = headerParts.join(' • ') || 'Рейс';
    title.style.display = 'block';
    title.style.marginBottom = '0';

    const citiesLine = document.createElement('span');
    if (citySummary) {
      citiesLine.textContent = `Города: ${citySummary}`;
      citiesLine.style.color = 'var(--text-muted)';
      citiesLine.style.fontSize = '13px';
      citiesLine.style.display = 'block';
      citiesLine.style.marginBottom = '4px';
    } else {
      citiesLine.hidden = true;
    }

    const marketplacesLine = document.createElement('span');
    if (marketplaceSummary) {
      marketplacesLine.textContent = `Маркетплейсы: ${marketplaceSummary}`;
      marketplacesLine.style.color = 'var(--text-muted)';
      marketplacesLine.style.fontSize = '13px';
      marketplacesLine.style.display = 'block';
      marketplacesLine.style.marginBottom = '4px';
    } else {
      marketplacesLine.hidden = true;
    }

    const warehousesLine = document.createElement('span');
    if (warehouseSummary) {
      warehousesLine.textContent = `Склады: ${warehouseSummary}`;
      warehousesLine.style.color = 'var(--text-muted)';
      warehousesLine.style.fontSize = '13px';
      warehousesLine.style.display = 'block';
      warehousesLine.style.marginBottom = '4px';
    } else {
      warehousesLine.hidden = true;
    }

    const groupCount = typeof route.count === 'number' ? route.count : Array.isArray(route.schedule_ids) ? route.schedule_ids.length : 0;
    const countLine = document.createElement('span');
    if (groupCount > 1) {
      countLine.textContent = `Рейсов в группе: ${groupCount}`;
      countLine.style.color = 'var(--text-muted)';
      countLine.style.fontSize = '13px';
      countLine.style.display = 'flex';
      countLine.style.alignItems = 'center';
      countLine.style.gap = '8px';
      countLine.style.marginBottom = '4px';

      const toggleGroupButton = document.createElement('button');
      toggleGroupButton.type = 'button';
      toggleGroupButton.dataset.action = 'toggle-group-payload';
      toggleGroupButton.textContent = 'Раскрыть';
      toggleGroupButton.setAttribute('aria-expanded', 'false');
      countLine.append(toggleGroupButton);
    }

    const status = document.createElement('span');
    status.dataset.role = 'assigned-status';
    const statusList = Array.isArray(route.status_list)
      ? route.status_list.map((value) => toCityString(value)).filter((value) => Boolean(value))
      : [];
    const primaryStatus = toCityString(route.status || (statusList[0] ?? ''));
    const statusLabel = statusList.length > 1
      ? statusList.join(', ')
      : (statusList[0] ?? primaryStatus);
    if (statusLabel) {
      const prefix = statusList.length > 1 ? 'Статусы: ' : 'Статус: ';
      status.textContent = `${prefix}${statusLabel}`;
    } else {
      status.textContent = '';
    }
    status.style.color = 'var(--text-muted)';
    status.style.fontSize = '13px';
    if (status.textContent) {
      status.style.display = 'block';
      status.style.marginBottom = '4px';
    }

    const gateLine = document.createElement('span');
    const gateSources = [route.unloading_gate, route.gate];
    let gateValue = '';
    for (const source of gateSources) {
      if (typeof source === 'number' && Number.isFinite(source)) {
        gateValue = String(source);
        break;
      }
      if (typeof source === 'string') {
        const trimmed = source.trim();
        if (trimmed) {
          gateValue = trimmed;
          break;
        }
      }
    }
    if (gateValue) {
      gateLine.textContent = `Ворота: ${gateValue}`;
      gateLine.style.color = 'var(--text-muted)';
      gateLine.style.fontSize = '13px';
      gateLine.style.display = 'block';
      gateLine.style.marginBottom = '4px';
    } else {
      gateLine.hidden = true;
    }

    const commentLine = document.createElement('span');
    const commentSources = [route.driver_comment, route.status_comment];
    let commentValue = '';
    for (const source of commentSources) {
      if (typeof source === 'string') {
        const trimmed = source.trim();
        if (trimmed) {
          commentValue = trimmed;
          break;
        }
      }
    }
    const messageAtRaw = typeof route.driver_message_at === 'string'
      ? route.driver_message_at.trim()
      : '';
    const formattedMessageAt = formatDriverStatusTime(messageAtRaw);
    if (commentValue) {
      commentLine.textContent = formattedMessageAt
        ? `Комментарий: ${commentValue} (обновлено ${formattedMessageAt})`
        : `Комментарий: ${commentValue}`;
      commentLine.style.color = 'var(--text-muted)';
      commentLine.style.fontSize = '13px';
      commentLine.style.display = 'block';
      commentLine.style.marginBottom = '4px';
    } else if (formattedMessageAt) {
      commentLine.textContent = `Обновлено: ${formattedMessageAt}`;
      commentLine.style.color = 'var(--text-muted)';
      commentLine.style.fontSize = '13px';
      commentLine.style.display = 'block';
      commentLine.style.marginBottom = '4px';
    } else {
      commentLine.hidden = true;
    }

    const actions = document.createElement('div');
    actions.className = 'assigned-actions';
    actions.style.marginTop = '8px';

    const rawScheduleIds = Array.isArray(route.schedule_ids)
      ? route.schedule_ids
        .map((id) => Number(id))
        .filter((id) => Number.isInteger(id) && id > 0)
      : [];
    const scheduleIds = Array.from(new Set(rawScheduleIds));
    scheduleIds.sort((a, b) => a - b);
    scheduleIds.forEach((id) => activeScheduleIds.add(id));
    const idsString = scheduleIds.join(',');
    let idsKey = normalizeIdsKey(scheduleIds);
    if (!idsKey) {
      const fallbackParts = [
        route.group_id,
        route.id,
        route.route_id,
        route.dt,
        route.destination,
        route.marketplace,
        marketplaceSummary,
        warehouseSummary,
        citySummary,
        index
      ];
      idsKey = normalizeIdsKey(fallbackParts);
      if (!idsKey) {
        idsKey = `route-${index}`;
      }
    }

    const statusButtons = document.createElement('div');
    statusButtons.className = 'assigned-status-buttons';
    STATUS_OPTIONS.forEach(({ value, label }) => {
      const statusButton = document.createElement('button');
      statusButton.type = 'button';
      statusButton.textContent = label;
      statusButton.dataset.status = value;
      statusButton.dataset.ids = idsString;
      statusButton.classList.add('status-action');
      statusButton.setAttribute('aria-pressed', 'false');
      if (scheduleIds.length === 0) {
        statusButton.disabled = true;
      }
      statusButtons.append(statusButton);
    });

    const releaseButton = document.createElement('button');
    releaseButton.type = 'button';
    releaseButton.dataset.action = 'release';
    releaseButton.dataset.ids = idsString;
    releaseButton.textContent = 'Снять рейс';
    releaseButton.classList.add('status-action', 'release-action');
    if (scheduleIds.length === 0) {
      releaseButton.disabled = true;
    }

    actions.append(statusButtons, releaseButton);

    const detailsForm = document.createElement('form');
    detailsForm.className = 'status-details-form';
    detailsForm.hidden = true;
    detailsForm.style.marginTop = '8px';

    const gateLabel = document.createElement('label');
    gateLabel.textContent = 'Номер ворот';
    gateLabel.style.display = 'block';
    gateLabel.style.fontSize = '13px';
    gateLabel.style.marginBottom = '4px';
    const gateInput = document.createElement('input');
    gateInput.type = 'text';
    gateInput.name = 'gate';
    gateInput.placeholder = 'Введите номер ворот';
    gateInput.autocomplete = 'off';
    gateInput.style.width = '100%';
    gateInput.style.boxSizing = 'border-box';
    gateInput.style.marginTop = '4px';
    gateLabel.append(gateInput);

    const commentLabel = document.createElement('label');
    commentLabel.textContent = 'Комментарий';
    commentLabel.style.display = 'block';
    commentLabel.style.fontSize = '13px';
    commentLabel.style.margin = '8px 0 4px';
    const commentInput = document.createElement('textarea');
    commentInput.name = 'comment';
    commentInput.rows = 2;
    commentInput.placeholder = 'Уточнение для склада';
    commentInput.style.width = '100%';
    commentInput.style.boxSizing = 'border-box';
    commentLabel.append(commentInput);

    const formControls = document.createElement('div');
    formControls.className = 'status-details-controls';
    formControls.style.display = 'flex';
    formControls.style.gap = '8px';
    formControls.style.marginTop = '8px';

    const submitBtn = document.createElement('button');
    submitBtn.type = 'submit';
    submitBtn.textContent = 'Отправить статус';

    const cancelBtn = document.createElement('button');
    cancelBtn.type = 'button';
    cancelBtn.dataset.action = 'cancel-status-details';
    cancelBtn.textContent = 'Отмена';

    formControls.append(submitBtn, cancelBtn);
    detailsForm.append(gateLabel, commentLabel, formControls);

    card.dataset.ids = idsString;
    card.dataset.gate = gateValue;
    card.dataset.comment = commentValue;
    card.dataset.messageAt = messageAtRaw;
    card.dataset.detailsKey = idsKey;

    const payloadSummary = normalizePayloadSummary(route.payload_summary, route.city_breakdown);
    const routeCities = Array.isArray(route.cities) ? route.cities : [];
    if (payloadSummary && routeCities.length > 0) {
      if (!Array.isArray(payloadSummary.cityBreakdown)) {
        payloadSummary.cityBreakdown = [];
      }
      const cityBreakdown = payloadSummary.cityBreakdown;
      const existingCities = new Set();

      cityBreakdown.forEach((entry) => {
        if (!entry || typeof entry !== 'object') {
          return;
        }
        const normalizedName = toCityString(entry.name) || 'Без города';
        entry.name = normalizedName;
        existingCities.add(normalizedName.toLowerCase());
      });

      routeCities.forEach((city) => {
        let cityName = '';
        if (city && typeof city === 'object') {
          cityName = toCityString(city.name ?? city.city ?? city.title ?? city.value ?? city.label ?? '');
          if (!cityName && typeof city.text === 'string') {
            cityName = toCityString(city.text);
          }
        } else {
          cityName = toCityString(city);
        }
        const normalizedName = cityName || 'Без города';
        const key = normalizedName.toLowerCase();
        if (existingCities.has(key)) {
          return;
        }
        cityBreakdown.push({
          name: normalizedName,
          bucket: {
            standard: { count: 0, volume: 0 },
            pallets: { count: 0, volume: 0 },
            customGroups: [],
            totalVolume: { volume: 0 },
            palletsTotal: 0,
            manualPalletsTotal: 0,
            calculatedPalletsTotal: 0
          }
        });
        existingCities.add(key);
      });

      cityBreakdown.sort((a, b) => {
        const nameA = toCityString(a?.name) || 'Без города';
        const nameB = toCityString(b?.name) || 'Без города';
        return nameA.localeCompare(nameB, 'ru', { sensitivity: 'base' });
      });
    }
    const header = document.createElement('div');
    header.className = 'assigned-card-header';
    header.append(title);

    if (payloadSummary && payloadSummary.palletsTotal != null) {
      const palletsBadge = document.createElement('span');
      palletsBadge.className = 'assigned-pallets-badge';
      palletsBadge.textContent = `Паллеты: ${formatCountValue(payloadSummary.palletsTotal)} шт`;
      header.append(palletsBadge);
    }

    const payloadBlock = createAssignedPayloadBlock(payloadSummary);
    if (payloadBlock && groupCount > 1) {
      payloadBlock.hidden = true;
    }
    if (groupCount > 1) {
      const toggleGroupButton = countLine.querySelector('button[data-action="toggle-group-payload"]');
      if (toggleGroupButton) {
        toggleGroupButton.hidden = !payloadBlock;
      }
    }

    const content = [header];
    if (groupCount > 1) content.push(countLine);
    if (!citiesLine.hidden) content.push(citiesLine);
    if (!marketplacesLine.hidden) content.push(marketplacesLine);
    if (!warehousesLine.hidden) content.push(warehousesLine);
    if (payloadBlock) {
      content.push(payloadBlock);
    }
    if (status.textContent) content.push(status);
    if (gateValue) content.push(gateLine);
    if (!commentLine.hidden) content.push(commentLine);
    const chatButton = document.createElement('button');
    chatButton.type = 'button';
    chatButton.className = 'assigned-chat-button';
    chatButton.dataset.action = 'open-chat';
    chatButton.dataset.ids = idsString;
    chatButton.textContent = 'Написать администратору';
    chatButton.disabled = scheduleIds.length === 0;

    card.dataset.chatTitle = title.textContent || '';
    card.dataset.marketplace = marketplaceSummary || toCityString(route.marketplace || '');
    card.dataset.warehouses = warehouseSummary;
    card.dataset.cities = citySummary;
    card.dataset.dt = route.dt || '';
    card.dataset.status = primaryStatus;
    card.dataset.statusLabel = statusLabel || '';
    const statusCountValue = statusList.length > 0
      ? statusList.length
      : (statusLabel ? 1 : (primaryStatus ? 1 : 0));
    card.dataset.statusCount = String(statusCountValue);

    content.push(actions, chatButton, detailsForm);
    card.append(...content);
    applyCardStatusState(card, primaryStatus);
    assignedList.append(card);
  });

  if (Number.isInteger(state.chat.scheduleId) && state.chat.scheduleId > 0
    && !activeScheduleIds.has(state.chat.scheduleId)) {
    resetDriverChat();
  }
}

function updateConfirmState() {
  const hasSelection = state.selectedRoutes.size > 0;
  const canConfirm = hasSelection && state.profileCompleted;
  confirmBtn.disabled = !canConfirm;
}

function hideStatusForm(form) {
  if (!form) return;
  form.hidden = true;
  form.dataset.status = '';
  form.dataset.ids = '';
  const gateInput = form.querySelector('input[name="gate"]');
  if (gateInput) {
    gateInput.value = '';
  }
  const commentInput = form.querySelector('textarea[name="comment"]');
  if (commentInput) {
    commentInput.value = '';
  }
}

async function sendStatusUpdate(ids, status, details = {}) {
  if (!Array.isArray(ids) || ids.length === 0 || !status) {
    throw new Error('Некорректные данные для обновления статуса.');
  }
  setAssignedFeedback('Обновляем статус…', 'info');
  const payload = { schedule_ids: ids, status };
  if (Object.prototype.hasOwnProperty.call(details, 'gate')) {
    payload.gate = details.gate;
    payload.unloading_gate = details.gate;
  }
  if (Object.prototype.hasOwnProperty.call(details, 'unloading_gate')) {
    payload.unloading_gate = details.unloading_gate;
    if (!Object.prototype.hasOwnProperty.call(payload, 'gate')) {
      payload.gate = details.unloading_gate;
    }
  }
  if (Object.prototype.hasOwnProperty.call(details, 'comment')) {
    payload.comment = details.comment;
    payload.driver_comment = details.comment;
  }
  if (Object.prototype.hasOwnProperty.call(details, 'driver_comment')) {
    payload.driver_comment = details.driver_comment;
    if (!Object.prototype.hasOwnProperty.call(payload, 'comment')) {
      payload.comment = details.driver_comment;
    }
  }
  try {
    let data;
    try {
      data = await fetchJSON('api/update_status.php', {
        method: 'POST',
        body: JSON.stringify(payload)
      });
    } catch (primaryError) {
      const message = primaryError?.message ? String(primaryError.message) : '';
      if (message.includes('404')) {
        data = await fetchJSON('api/update_route_status.php', {
          method: 'POST',
          body: JSON.stringify(payload)
        });
      } else {
        throw primaryError;
      }
    }
    updateAssignedRoutes(data.activeRoutes || []);
    if (state.currentDate) {
      await loadRoutes(state.currentDate);
    }
    setAssignedFeedback('Статус обновлён.', 'success');
    return data;
  } catch (error) {
    setAssignedFeedback(error.message, 'error');
    throw error;
  }
}

async function loadBootstrap() {
  try {
    const params = new URLSearchParams();
    const marketplace = toCityString(state.currentMarketplace);
    if (marketplace) {
      params.set('marketplace', marketplace);
    }
    const url = params.toString()
      ? `api/bootstrap.php?${params.toString()}`
      : 'api/bootstrap.php';
    const data = await fetchJSON(url);
    showProfile(data.profile || {});
    const responseMarketplace = toCityString(
      data.currentMarketplace ?? state.currentMarketplace ?? ''
    );
    if (responseMarketplace !== state.currentMarketplace) {
      state.currentMarketplace = responseMarketplace;
    }
    if (Array.isArray(data.marketplaces)) {
      showMarketplaces(data.marketplaces);
    } else {
      marketplaceSelect.value = state.currentMarketplace || '';
    }
    showCities(data.cities || []);
    updateAssignedRoutes(data.assignedRoutes || []);
    state.profileCompleted = Boolean(
      data.profile?.fio && data.profile?.phone &&
      data.profile?.car_number && data.profile?.car_brand
    );
    if (state.currentCity && isCityAvailable(state.currentCity)) {
      await loadDates(state.currentCity);
    }
  } catch (error) {
    selectionFeedback.textContent = error.message;
    selectionFeedback.className = 'feedback error';
  }
  updateConfirmState();
}

async function loadCities(marketplace) {
  const params = new URLSearchParams();
  const normalizedMarketplace = toCityString(marketplace);
  if (normalizedMarketplace) {
    params.set('marketplace', normalizedMarketplace);
  }
  const url = params.toString()
    ? `api/get_cities.php?${params.toString()}`
    : 'api/get_cities.php';
  try {
    const data = await fetchJSON(url);
    const responseMarketplace = toCityString(
      data.currentMarketplace ?? normalizedMarketplace ?? state.currentMarketplace
    );
    if (responseMarketplace !== state.currentMarketplace) {
      state.currentMarketplace = responseMarketplace;
    }
    if (Array.isArray(data.marketplaces)) {
      showMarketplaces(data.marketplaces);
    } else {
      marketplaceSelect.value = state.currentMarketplace || '';
    }
    showCities(data.cities || []);
  } catch (error) {
    showCities([]);
    selectionFeedback.textContent = error.message;
    selectionFeedback.className = 'feedback error';
  }
}

async function loadDates(city) {
  const normalizedCity = toCityString(city);
  state.currentCity = normalizedCity;
  state.currentDate = '';
  state.selectedRoutes.clear();
  updateConfirmState();
  routesContainer.innerHTML = '<div class="empty-state">Выберите дату отправления.</div>';
  selectionFeedback.textContent = '';
  try {
    const params = new URLSearchParams({ city: normalizedCity });
    if (state.currentMarketplace) {
      params.set('marketplace', state.currentMarketplace);
    }
    const data = await fetchJSON(`api/get_dates.php?${params.toString()}`);
    showDates(data.dates || []);
  } catch (error) {
    showDates([]);
    selectionFeedback.textContent = error.message;
    selectionFeedback.className = 'feedback error';
  }
}

async function loadRoutes(date) {
  state.currentDate = date;
  state.selectedRoutes.clear();
  updateConfirmState();
  selectionFeedback.textContent = '';
  routesContainer.innerHTML = '<div class="empty-state">Загрузка отправлений…</div>';
  try {
    const data = await fetchJSON('api/get_routes.php', {
      method: 'POST',
      body: JSON.stringify({
        marketplace: state.currentMarketplace,
        city: state.currentCity,
        date
      })
    });
    state.profileCompleted = Boolean(data.profileCompleted);
    state.routeSearch = '';
    if (routeSearchInput) {
      routeSearchInput.value = '';
    }
    renderRoutes(data.routes || []);
    if (!state.profileCompleted) {
      selectionFeedback.textContent = 'Чтобы закрепить рейсы, заполните профиль водителя.';
      selectionFeedback.className = 'feedback error';
    }
  } catch (error) {
    routesContainer.innerHTML = '<div class="empty-state">Не удалось загрузить рейсы.</div>';
    selectionFeedback.textContent = error.message;
    selectionFeedback.className = 'feedback error';
    updateConfirmState();
  }
}

profileForm.addEventListener('submit', async (event) => {
  event.preventDefault();
  profileFeedback.textContent = '';
  profileFeedback.className = 'feedback';
  const formData = new FormData(profileForm);
  const payload = Object.fromEntries(formData.entries());
  try {
    const data = await fetchJSON('api/save_profile.php', {
      method: 'POST',
      body: JSON.stringify(payload)
    });
    showProfile(data.profile || {});
    profileFeedback.textContent = 'Данные успешно сохранены.';
    profileFeedback.className = 'feedback success';
    state.profileCompleted = true;
    updateConfirmState();
  } catch (error) {
    profileFeedback.textContent = error.message;
    profileFeedback.className = 'feedback error';
  }
});

marketplaceSelect.addEventListener('change', async (event) => {
  const marketplace = toCityString(event.target.value);
  state.currentMarketplace = marketplace;
  state.currentCity = '';
  state.currentDate = '';
  state.selectedRoutes.clear();
  state.cities = [];
  selectionFeedback.textContent = '';
  selectionFeedback.className = 'feedback';
  citySelect.innerHTML = '<option value="">Загрузка…</option>';
  citySelect.value = '';
  datesList.innerHTML = '<div class="empty-state">Сначала выберите город.</div>';
  routesContainer.innerHTML = '<div class="empty-state">Сначала выберите город и дату.</div>';
  updateConfirmState();
  try {
    await loadCities(marketplace);
  } catch (error) {
    // Ошибка уже обработана внутри loadCities
  }
});

citySelect.addEventListener('change', async (event) => {
  const city = toCityString(event.target.value);
  state.currentDate = '';
  state.selectedRoutes.clear();
  if (routeSearchInput) {
    state.routeSearch = '';
    routeSearchInput.value = '';
  }
  updateConfirmState();
  datesList.querySelectorAll('button').forEach((button) => button.classList.remove('active'));
  if (!city) {
    showDates([]);
    routesContainer.innerHTML = '<div class="empty-state">Сначала выберите город.</div>';
    return;
  }
  await loadDates(city);
});

datesList.addEventListener('click', async (event) => {
  const button = event.target.closest('button[data-date]');
  if (!button) return;
  const date = button.dataset.date;
  state.currentDate = date;
  datesList.querySelectorAll('button').forEach((btn) => btn.classList.remove('active'));
  button.classList.add('active');
  await loadRoutes(date);
});

routesContainer.addEventListener('change', (event) => {
  const checkbox = event.target;
  if (!(checkbox instanceof HTMLInputElement) || checkbox.type !== 'checkbox') {
    return;
  }
  const id = checkbox.value;
  if (checkbox.checked) {
    state.selectedRoutes.add(id);
  } else {
    state.selectedRoutes.delete(id);
  }
  const route = state.allRoutes.find((item) => item && String(item.id) === id);
  if (route) {
    route.selected = checkbox.checked;
  }
  updateConfirmState();
});

if (routeSearchInput) {
  routeSearchInput.addEventListener('input', () => {
    state.routeSearch = routeSearchInput.value || '';
    if (!state.currentDate || state.allRoutes.length === 0) {
      return;
    }
    renderRoutes();
  });
}

confirmBtn.addEventListener('click', async () => {
  if (!state.currentCity || !state.currentDate) {
    selectionFeedback.textContent = 'Выберите город и дату.';
    selectionFeedback.className = 'feedback error';
    return;
  }
  const selected = Array.from(state.selectedRoutes).map((id) => {
    const numeric = Number(id);
    return Number.isFinite(numeric) ? numeric : id;
  });
  if (selected.length === 0) {
    selectionFeedback.textContent = 'Отметьте хотя бы один рейс.';
    selectionFeedback.className = 'feedback error';
    return;
  }
  selectionFeedback.textContent = 'Сохраняем выбор…';
  selectionFeedback.className = 'feedback info';
  confirmBtn.disabled = true;
  try {
    const data = await fetchJSON('api/confirm_routes.php', {
      method: 'POST',
      body: JSON.stringify({
        marketplace: state.currentMarketplace,
        city: state.currentCity,
        date: state.currentDate,
        selected
      })
    });
    selectionFeedback.textContent = 'Рейсы успешно закреплены.';
    selectionFeedback.className = 'feedback success';
    updateAssignedRoutes(data.activeRoutes || []);
    await loadRoutes(state.currentDate);
  } catch (error) {
    selectionFeedback.textContent = error.message;
    selectionFeedback.className = 'feedback error';
  } finally {
    updateConfirmState();
  }
});

assignedList.addEventListener('click', async (event) => {
  const card = event.target.closest('.assigned-card');
  if (card) {
    clearAssignedFeedback();
  }
  const chatButton = event.target.closest('button[data-action="open-chat"]');
  if (chatButton) {
    event.preventDefault();
    const ids = parseScheduleIds(chatButton.dataset.ids || '');
    const info = {};
    if (card) {
      info.title = card.dataset.chatTitle || '';
      info.marketplace = card.dataset.marketplace || '';
      info.warehouses = card.dataset.warehouses || '';
      info.cities = card.dataset.cities || '';
      info.date = card.dataset.dt || '';
      info.status = card.dataset.statusLabel || card.dataset.status || '';
    }
    openDriverChat(ids, info);
    return;
  }

  const togglePayloadButton = event.target.closest('button[data-action="toggle-group-payload"]');
  if (togglePayloadButton) {
    event.preventDefault();
    const targetCard = togglePayloadButton.closest('.assigned-card');
    if (!targetCard) {
      return;
    }
    const payloadBlock = targetCard.querySelector('.assigned-pallets-block');
    if (!payloadBlock) {
      return;
    }
    const shouldShow = payloadBlock.hidden;
    payloadBlock.hidden = !shouldShow;
    togglePayloadButton.textContent = shouldShow ? 'Скрыть' : 'Раскрыть';
    togglePayloadButton.setAttribute('aria-expanded', shouldShow ? 'true' : 'false');
    return;
  }

  const statusButton = event.target.closest('button[data-status]');
  if (statusButton) {
    event.preventDefault();
    const status = statusButton.dataset.status || '';
    const ids = parseScheduleIds(statusButton.dataset.ids || '');
    const idsString = statusButton.dataset.ids || '';
    if (!status || ids.length === 0) {
      setAssignedFeedback('Не удалось определить данные для обновления статуса.', 'error');
      return;
    }
    if (STATUSES_REQUIRING_DETAILS.has(status)) {
      const card = statusButton.closest('.assigned-card');
      if (!card) {
        return;
      }
      const form = card.querySelector('.status-details-form');
      if (!form) {
        return;
      }
      form.dataset.status = status;
      form.dataset.ids = statusButton.dataset.ids || '';
      const gateInput = form.querySelector('input[name="gate"]');
      const commentInput = form.querySelector('textarea[name="comment"]');
      if (gateInput) {
        gateInput.value = card.dataset.gate || '';
      }
      if (commentInput) {
        commentInput.value = card.dataset.comment || '';
      }
      form.hidden = false;
      if (gateInput) {
        gateInput.focus();
      }
      return;
    }
    statusButton.disabled = true;
    try {
      await sendStatusUpdate(ids, status);
      updateAssignedCardHighlight(idsString, status);
    } catch (error) {
      // Ошибка уже отображена в assignedFeedback
    } finally {
      if (statusButton.isConnected) {
        statusButton.disabled = false;
      }
    }
    return;
  }

  const cancelButton = event.target.closest('button[data-action="cancel-status-details"]');
  if (cancelButton) {
    event.preventDefault();
    const form = cancelButton.closest('.status-details-form');
    if (form) {
      hideStatusForm(form);
    }
    return;
  }

  const releaseButton = event.target.closest('button[data-action="release"][data-ids]');
  if (!releaseButton) {
    return;
  }
  event.preventDefault();
  const ids = parseScheduleIds(releaseButton.dataset.ids || '');
  if (ids.length === 0) {
    setAssignedFeedback('Не удалось определить рейсы для снятия.', 'error');
    return;
  }
  releaseButton.disabled = true;
  try {
    setAssignedFeedback('Снимаем рейс…', 'info');
    const data = await fetchJSON('api/release_route.php', {
      method: 'POST',
      body: JSON.stringify({ schedule_ids: ids })
    });
    updateAssignedRoutes(data.activeRoutes || []);
    if (state.currentDate) {
      await loadRoutes(state.currentDate);
    }
    setAssignedFeedback('Рейс снят.', 'success');
  } catch (error) {
    setAssignedFeedback(error.message, 'error');
  } finally {
    if (releaseButton.isConnected) {
      releaseButton.disabled = false;
    }
  }
});

assignedList.addEventListener('submit', async (event) => {
  const form = event.target.closest('.status-details-form');
  if (!form) {
    return;
  }
  event.preventDefault();
  clearAssignedFeedback();
  const status = form.dataset.status || '';
  const ids = parseScheduleIds(form.dataset.ids || '');
  const idsString = form.dataset.ids || '';
  const gateInput = form.querySelector('input[name="gate"]');
  const commentInput = form.querySelector('textarea[name="comment"]');
  const gateValue = gateInput ? gateInput.value.trim() : '';
  const commentValue = commentInput ? commentInput.value.trim() : '';
  if (!status || ids.length === 0) {
    setAssignedFeedback('Некорректные данные формы статуса.', 'error');
    return;
  }
  if (STATUSES_REQUIRING_DETAILS.has(status)) {
    if (!gateValue) {
      setAssignedFeedback('Укажите номер ворот.', 'error');
      if (gateInput) {
        gateInput.focus();
      }
      return;
    }
  }
  const submitButton = form.querySelector('button[type="submit"]');
  if (submitButton) {
    submitButton.disabled = true;
  }
  try {
    await sendStatusUpdate(ids, status, { gate: gateValue, comment: commentValue || '' });
    hideStatusForm(form);
    updateAssignedCardHighlight(idsString, status);
  } catch (error) {
    // Ошибка уже отображена в assignedFeedback
  } finally {
    if (submitButton?.isConnected) {
      submitButton.disabled = false;
    }
  }
});

if (chatScheduleSelect) {
  chatScheduleSelect.addEventListener('change', (event) => {
    const nextId = Number(event.target.value);
    if (!Number.isInteger(nextId) || nextId <= 0 || nextId === state.chat.scheduleId) {
      return;
    }
    clearAssignedFeedback();
    if (chatTextarea) {
      chatTextarea.value = '';
    }
    setChatFormEnabled(false);
    loadDriverChatMessages(nextId);
  });
}

if (chatForm) {
  chatForm.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (!Number.isInteger(state.chat.scheduleId) || state.chat.scheduleId <= 0) {
      if (chatError) {
        chatError.textContent = 'Выберите рейс для переписки.';
      }
      return;
    }
    const text = chatTextarea ? chatTextarea.value.trim() : '';
    if (!text) {
      if (chatError) {
        chatError.textContent = 'Введите текст сообщения.';
      }
      if (chatTextarea) {
        chatTextarea.focus();
      }
      return;
    }
    if (chatError) {
      chatError.textContent = '';
    }
    setChatFormEnabled(false);
    try {
      const data = await fetchJSON('api/post_message.php', {
        method: 'POST',
        body: JSON.stringify({
          schedule_id: state.chat.scheduleId,
          message: text
        })
      });
      const messages = Array.isArray(data.messages) ? data.messages : [];
      state.chat.messages = messages;
      renderDriverChatMessages(messages);
      if (chatTextarea) {
        chatTextarea.value = '';
        chatTextarea.focus();
      }
      if (data.schedule) {
        updateDriverChatMetaFromSchedule(data.schedule);
        state.chat.info = { ...state.chat.info, schedule: data.schedule };
      }
    } catch (error) {
      if (chatError) {
        chatError.textContent = error.message;
      }
      if (chatTextarea) {
        chatTextarea.focus();
      }
    } finally {
      setChatFormEnabled(true);
    }
  });
}

resetDriverChat();
loadBootstrap();
