// 📄 main.js

const BRANCH_STORAGE_KEY = 'workprintera.branch.code';
const BRANCH_INFO_STORAGE_KEY = 'workprintera.branch.info';
const BRANCH_OPTIONS_STORAGE_KEY = 'workprintera.branch.options';
const IMPROVEMENT_API_URL = 'api/submit_improvement_request.php';
const IMPROVEMENTS_SECTION_KEY = 'improvements';
const IMPROVEMENT_SELECTION_STYLE_ID = 'improvement-selection-style';

window.currentBranch = window.currentBranch || null;
window.branchOptions = window.branchOptions || [];
window.currentActiveSection = window.currentActiveSection || 'dashboard';
let branchInitPromise = null;

function setActiveSection(section, tab = '') {
  const normalizedSection = section || 'unknown';
  const normalizedTab = tab || '';
  window.currentActiveSection = normalizedTab ? `${normalizedSection}:${normalizedTab}` : normalizedSection;
}

function getActiveSectionLabel() {
  if (window.currentActiveSection) {
    return window.currentActiveSection;
  }

  if (typeof window.driverActiveTab !== 'undefined') {
    return `drivers:${window.driverActiveTab}`;
  }

  return 'unknown';
}

if (typeof window.loadAdminUsers !== 'function') {
  window.loadAdminUsers = function () {
    if (window.AdminUsersModule && typeof window.AdminUsersModule.load === 'function') {
      return window.AdminUsersModule.load();
    }

    console.error('Модуль управления пользователями ещё не готов.');
    alert('Раздел управления пользователями ещё загружается. Попробуйте открыть его чуть позже.');
    return undefined;
  };
}

function safeSetLocalStorage(key, value) {
  try {
    window.localStorage.setItem(key, value);
  } catch (error) {
    console.warn('localStorage недоступен для записи:', error);
  }
}

function safeGetLocalStorage(key) {
  try {
    return window.localStorage.getItem(key);
  } catch (error) {
    console.warn('localStorage недоступен для чтения:', error);
    return null;
  }
}

function safeRemoveLocalStorage(key) {
  try {
    window.localStorage.removeItem(key);
  } catch (error) {
    console.warn('localStorage недоступен для удаления:', error);
  }
}

function populateBranchSelect(selectEl, options, selectedCode) {
  if (!selectEl) return;
  selectEl.innerHTML = '';

  if (!Array.isArray(options) || options.length === 0) {
    const option = document.createElement('option');
    option.value = '';
    option.textContent = 'Нет филиалов';
    selectEl.appendChild(option);
    selectEl.disabled = true;
    return;
  }

  options.forEach((optionData) => {
    const option = document.createElement('option');
    option.value = optionData.code;
    option.textContent = optionData.name;
    selectEl.appendChild(option);
  });

  if (selectedCode && options.some((item) => item.code === selectedCode)) {
    selectEl.value = selectedCode;
  } else {
    selectEl.value = options[0].code;
  }
}

function dispatchBranchChangedEvent() {
  if (!window.currentBranch) {
    return;
  }
  const event = new CustomEvent('branchChanged', {
    detail: { branch: window.currentBranch },
  });
  document.dispatchEvent(event);
}

function getCurrentBranchDetails() {
  const branch = window.currentBranch;

  if (!branch) {
    return {
      code: '',
      name: '',
      printTitle: '',
      displayName: 'выбранный филиал',
    };
  }

  if (typeof branch === 'string') {
    return {
      code: branch,
      name: '',
      printTitle: '',
      displayName: branch,
    };
  }

  const code = branch.code || '';
  const name = branch.name || '';
  const printTitle = branch.print && branch.print.title ? branch.print.title : '';
  const displayName = printTitle || name || code || 'выбранный филиал';

  return {
    code,
    name,
    printTitle,
    displayName,
  };
}

function applyBranchDefaultsToForms(branch) {
  // Функция для применения настроек филиала к формам (если нужно)
}

async function initBranchState() {
  if (branchInitPromise) {
    return branchInitPromise;
  }

  branchInitPromise = (async () => {
    const branchSelect = document.getElementById('branchSelect');
    if (branchSelect && !branchSelect.dataset.branchListenerAttached) {
      branchSelect.addEventListener('change', handleBranchSelectChange);
      branchSelect.dataset.branchListenerAttached = 'true';
    }

    let payload = null;

    try {
      const response = await fetch('get_branch.php', { credentials: 'include' });
      const data = await response.json().catch(() => null);
      if (response.ok && data && data.success) {
        payload = data;
      } else if (data && data.message) {
        console.error('Не удалось получить данные филиалов:', data.message);
      }
    } catch (error) {
      console.error('Ошибка запроса текущего филиала:', error);
    }

    if (payload) {
      const options = Array.isArray(payload.options) ? payload.options : [];
      window.branchOptions = options;
      if (payload.branch) {
        window.currentBranch = payload.branch;
      }

      if (window.currentBranch && window.currentBranch.code) {
        safeSetLocalStorage(BRANCH_STORAGE_KEY, window.currentBranch.code);
        safeSetLocalStorage(BRANCH_INFO_STORAGE_KEY, JSON.stringify(window.currentBranch));
      }
      if (options.length) {
        safeSetLocalStorage(BRANCH_OPTIONS_STORAGE_KEY, JSON.stringify(options));
      }

      if (branchSelect) {
        populateBranchSelect(branchSelect, options, window.currentBranch ? window.currentBranch.code : null);
        const canChange = Boolean(payload.can_change);
        branchSelect.disabled = !canChange;
        branchSelect.classList.toggle('branch-select--readonly', !canChange);
      }

      dispatchBranchChangedEvent();
      return;
    }

    const storedOptionsRaw = safeGetLocalStorage(BRANCH_OPTIONS_STORAGE_KEY);
    if (storedOptionsRaw) {
      try {
        const storedOptions = JSON.parse(storedOptionsRaw);
        if (Array.isArray(storedOptions)) {
          window.branchOptions = storedOptions;
        }
      } catch (error) {
        console.warn('Не удалось прочитать сохранённые варианты филиалов:', error);
        safeRemoveLocalStorage(BRANCH_OPTIONS_STORAGE_KEY);
      }
    }

    const storedBranchRaw = safeGetLocalStorage(BRANCH_INFO_STORAGE_KEY);
    let storedBranch = null;
    if (storedBranchRaw) {
      try {
        const parsed = JSON.parse(storedBranchRaw);
        if (parsed && typeof parsed === 'object') {
          storedBranch = parsed;
        }
      } catch (error) {
        console.warn('Не удалось прочитать сохранённый филиал:', error);
        safeRemoveLocalStorage(BRANCH_INFO_STORAGE_KEY);
      }
    }

    if (!storedBranch) {
      const storedCode = safeGetLocalStorage(BRANCH_STORAGE_KEY);
      if (storedCode && Array.isArray(window.branchOptions)) {
        storedBranch = window.branchOptions.find((item) => item.code === storedCode) || null;
      }
    }

    if (branchSelect && Array.isArray(window.branchOptions) && window.branchOptions.length > 0) {
      populateBranchSelect(branchSelect, window.branchOptions, storedBranch ? storedBranch.code : null);
    }

    if (storedBranch) {
      window.currentBranch = storedBranch;
      dispatchBranchChangedEvent();
    }
  })();

  return branchInitPromise;
}

async function handleBranchSelectChange(event) {
  const selectEl = event.currentTarget;
  const newCode = selectEl.value;
  const previousCode = window.currentBranch ? window.currentBranch.code : '';

  if (!newCode || newCode === previousCode) {
    return;
  }

  selectEl.disabled = true;

  try {
    const response = await fetch('set_branch.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      credentials: 'include',
      body: JSON.stringify({ branch: newCode }),
    });

    const data = await response.json().catch(() => null);

    if (!response.ok || !data || !data.success) {
      const errorMessage = (data && data.message) ? data.message : 'Не удалось сменить филиал.';
      throw new Error(errorMessage);
    }

    const options = Array.isArray(data.options) ? data.options : window.branchOptions;
    window.branchOptions = options;
    if (options && options.length) {
      safeSetLocalStorage(BRANCH_OPTIONS_STORAGE_KEY, JSON.stringify(options));
    }

    window.currentBranch = data.branch || null;
    if (window.currentBranch && window.currentBranch.code) {
      safeSetLocalStorage(BRANCH_STORAGE_KEY, window.currentBranch.code);
      safeSetLocalStorage(BRANCH_INFO_STORAGE_KEY, JSON.stringify(window.currentBranch));
    }

    populateBranchSelect(selectEl, window.branchOptions, window.currentBranch ? window.currentBranch.code : newCode);
    selectEl.disabled = false;
    selectEl.classList.remove('branch-select--readonly');

    dispatchBranchChangedEvent();
  } catch (error) {
    console.error('Ошибка смены филиала:', error);
    alert(error.message || 'Не удалось сменить филиал.');
    selectEl.value = previousCode;
    selectEl.disabled = false;
    if (!selectEl.disabled) {
      selectEl.classList.remove('branch-select--readonly');
    }
  }
}

document.addEventListener('branchChanged', (event) => {
  applyBranchDefaultsToForms(event.detail ? event.detail.branch : null);
});

function fillImprovementHiddenFields() {
  const urlInput = document.getElementById('improvementUrl');
  if (urlInput) {
    urlInput.value = window.location.href;
  }

  const sectionInput = document.getElementById('improvementSection');
  if (sectionInput) {
    sectionInput.value = getActiveSectionLabel();
  }

  const adminIdInput = document.getElementById('improvementAdminId');
  if (adminIdInput) {
    adminIdInput.value = window.currentAdminId || '';
  }

  const contactInput = document.getElementById('improvementContact');
  if (contactInput) {
    contactInput.value = window.currentImprovementContact || '';
  }
}

function ensureImprovementSelectionStyles() {
  if (document.getElementById(IMPROVEMENT_SELECTION_STYLE_ID)) return;

  const style = document.createElement('style');
  style.id = IMPROVEMENT_SELECTION_STYLE_ID;
  style.textContent = `
    body.improvement-selection-active { cursor: crosshair !important; }
    .improvement-selection-highlight { outline: 2px solid #f97316 !important; outline-offset: 2px; cursor: crosshair !important; }
  `;
  document.head.appendChild(style);
}

function setImprovementSelectionMode(isSelectionMode) {
  const modal = document.getElementById('improvementModal');
  if (!modal) return;

  modal.classList.toggle('improvement-modal--selection', Boolean(isSelectionMode));
}

const improvementSelection = {
  active: false,
  hoveredEl: null,
  selectedEl: null,
};

function buildElementSelector(element) {
  if (!element || !element.tagName) return '';
  if (element.id) {
    return `#${element.id}`;
  }
  const classes = Array.from(element.classList || []).filter(Boolean);
  if (classes.length) {
    return `${element.tagName.toLowerCase()}.${classes.join('.')}`;
  }
  return element.tagName.toLowerCase();
}

function buildElementLabel(element) {
  if (!element || !element.tagName) return '';
  const tag = element.tagName.toLowerCase();
  const idPart = element.id ? `#${element.id}` : '';
  const classPart = Array.from(element.classList || [])
    .filter(Boolean)
    .slice(0, 3)
    .map((cls) => `.${cls}`)
    .join('');
  return `${tag}${idPart}${classPart}` || tag;
}

function removeSelectionHighlight(element) {
  if (element && element.classList) {
    element.classList.remove('improvement-selection-highlight');
  }
}

function highlightElement(element) {
  if (!element || !element.classList) return;
  element.classList.add('improvement-selection-highlight');
}

function updateSelectorPreview(selector, label) {
  const previewEl = document.getElementById('improvementSelectorPreview');
  const displayEl = document.getElementById('improvementSelectorDisplay');
  const selectorInput = document.getElementById('improvementElementSelector');
  const labelInput = document.getElementById('improvementElementLabel');

  const selectorText = selector || '';
  const labelText = label || '';

  if (selectorInput) selectorInput.value = selectorText;
  if (labelInput) labelInput.value = labelText;
  if (displayEl) {
    displayEl.value = selectorText || labelText || 'Элемент не выбран';
  }
  if (previewEl) {
    const hasPreview = Boolean(selectorText || labelText);
    previewEl.textContent = hasPreview
      ? `Предпросмотр: ${labelText || selectorText}`
      : 'Предпросмотр: нет данных';
  }
}

function clearSelectorPreview() {
  updateSelectorPreview('', '');
  if (improvementSelection.selectedEl) {
    removeSelectionHighlight(improvementSelection.selectedEl);
  }
  improvementSelection.selectedEl = null;
}

function handleSelectionHover(event) {
  if (!improvementSelection.active) return;
  const modal = document.getElementById('improvementModal');
  const target = event.target;

  if (!target || (modal && modal.contains(target))) return;

  if (improvementSelection.hoveredEl && improvementSelection.hoveredEl !== improvementSelection.selectedEl) {
    removeSelectionHighlight(improvementSelection.hoveredEl);
  }

  improvementSelection.hoveredEl = target;
  if (target !== improvementSelection.selectedEl) {
    highlightElement(target);
  }
}

function finishImprovementSelection() {
  improvementSelection.active = false;
  document.body.classList.remove('improvement-selection-active');
  document.removeEventListener('mouseover', handleSelectionHover, true);
  document.removeEventListener('click', handleSelectionClick, true);
  setImprovementSelectionMode(false);

  if (improvementSelection.hoveredEl && improvementSelection.hoveredEl !== improvementSelection.selectedEl) {
    removeSelectionHighlight(improvementSelection.hoveredEl);
  }
  improvementSelection.hoveredEl = null;
}

function handleSelectionClick(event) {
  if (!improvementSelection.active) return;

  const modal = document.getElementById('improvementModal');
  if (modal && modal.contains(event.target)) return;

  event.preventDefault();
  event.stopPropagation();
  event.stopImmediatePropagation();

  const target = event.target;
  if (!target) return;

  if (improvementSelection.selectedEl && improvementSelection.selectedEl !== target) {
    removeSelectionHighlight(improvementSelection.selectedEl);
  }

  improvementSelection.selectedEl = target;
  highlightElement(target);

  const selector = buildElementSelector(target);
  const label = buildElementLabel(target);
  updateSelectorPreview(selector, label);

  finishImprovementSelection();
}

function startImprovementSelection() {
  ensureImprovementSelectionStyles();
  improvementSelection.active = true;
  document.body.classList.add('improvement-selection-active');
  setImprovementSelectionMode(true);

  document.addEventListener('mouseover', handleSelectionHover, true);
  document.addEventListener('click', handleSelectionClick, true);
}

function resetImprovementSelection(clearFields = false) {
  finishImprovementSelection();
  removeSelectionHighlight(improvementSelection.hoveredEl);
  removeSelectionHighlight(improvementSelection.selectedEl);
  improvementSelection.hoveredEl = null;
  improvementSelection.selectedEl = null;
  if (clearFields) {
    clearSelectorPreview();
  }
}

function updateScreenshotPreview() {
  const input = document.getElementById('improvementScreenshot');
  const preview = document.getElementById('improvementScreenshotPreview');
  if (!input || !preview) return;

  const file = input.files && input.files[0];
  preview.textContent = file ? `Выбран: ${file.name}` : 'Файл не выбран';
}

function clearScreenshotInput() {
  const input = document.getElementById('improvementScreenshot');
  if (input) {
    input.value = '';
  }
  updateScreenshotPreview();
}

function toggleImprovementModal(isOpen) {
  const modal = document.getElementById('improvementModal');
  if (!modal) return;

  modal.style.display = isOpen ? 'flex' : 'none';
  modal.classList.toggle('show', isOpen);

  if (isOpen) {
    setImprovementSelectionMode(false);
    fillImprovementHiddenFields();
    const statusEl = document.getElementById('improvementStatus');
    if (statusEl) {
      statusEl.textContent = '';
      statusEl.style.color = '#1f1f1f';
    }
  } else {
    resetImprovementSelection(true);
    clearScreenshotInput();
  }
}

function validateImprovementPayload(payload) {
  if (!payload.title) {
    return 'Заполните тему запроса.';
  }
  if (!payload.description) {
    return 'Опишите задачу подробнее.';
  }
  return '';
}

async function submitImprovementRequest(event) {
  event.preventDefault();
  const form = event.target;
  const statusEl = document.getElementById('improvementStatus');
  const submitBtn = form.querySelector('button[type="submit"]');

  const payload = {
    title: (form.title?.value || '').trim(),
    description: (form.description?.value || '').trim(),
    contact: (window.currentImprovementContact || (form.contact?.value || '')).trim(),
    element_selector: (form.element_selector?.value || '').trim(),
    element_label: (form.element_label?.value || '').trim(),
    comment: (form.comment?.value || '').trim(),
    current_url: document.getElementById('improvementUrl')?.value || window.location.href,
    active_section: document.getElementById('improvementSection')?.value || getActiveSectionLabel(),
    admin_id: document.getElementById('improvementAdminId')?.value || (window.currentAdminId || ''),
  };

  const validationMessage = validateImprovementPayload(payload);
  if (validationMessage) {
    if (statusEl) {
      statusEl.textContent = validationMessage;
      statusEl.style.color = '#d32f2f';
    }
    return;
  }

  if (statusEl) {
    statusEl.textContent = 'Отправляем запрос…';
    statusEl.style.color = '#1f1f1f';
  }
  if (submitBtn) {
    submitBtn.disabled = true;
    submitBtn.textContent = 'Отправка…';
  }

  try {
    const formData = new FormData();
    formData.set('title', payload.title);
    formData.set('description', payload.description);
    formData.set('contact', payload.contact);
    formData.set('current_url', payload.current_url);
    formData.set('active_section', payload.active_section);
    formData.set('admin_id', payload.admin_id);
    formData.set('element_selector', payload.element_selector);
    formData.set('element_label', payload.element_label);
    formData.set('comment', payload.comment);

    const screenshotInput = document.getElementById('improvementScreenshot');
    if (screenshotInput && screenshotInput.files && screenshotInput.files[0]) {
      formData.set('screenshot', screenshotInput.files[0]);
    }

    const response = await fetch(IMPROVEMENT_API_URL, {
      method: 'POST',
      credentials: 'include',
      body: formData,
    });

    const data = await response.json().catch(() => null);

    if (!response.ok || !data || !data.success) {
      const message = (data && data.message) ? data.message : 'Не удалось отправить запрос на доработку.';
      throw new Error(message);
    }

    if (statusEl) {
      statusEl.textContent = data.message || 'Запрос отправлен.';
      statusEl.style.color = '#1f8c3a';
    }

    form.reset();
    fillImprovementHiddenFields();
    resetImprovementSelection(true);
    clearScreenshotInput();
  } catch (error) {
    console.error('Ошибка отправки запроса на доработку:', error);
    if (statusEl) {
      statusEl.textContent = error.message || 'Ошибка отправки запроса.';
      statusEl.style.color = '#d32f2f';
    }
  } finally {
    if (submitBtn) {
      submitBtn.disabled = false;
      submitBtn.textContent = 'Отправить';
    }
  }
}

function initImprovementControls() {
  const openBtn = document.getElementById('improvementBtn');
  const cancelBtn = document.getElementById('improvementCancel');
  const closeBtn = document.getElementById('improvementModalClose');
  const selectBtn = document.getElementById('improvementSelectElement');
  const resetBtn = document.getElementById('improvementResetElement');
  const screenshotInput = document.getElementById('improvementScreenshot');
  const modal = document.getElementById('improvementModal');
  const form = document.getElementById('improvementForm');

  if (!openBtn || !modal || !form) return;

  openBtn.addEventListener('click', () => {
    toggleImprovementModal(true);
  });

  if (cancelBtn) {
    cancelBtn.addEventListener('click', () => {
      toggleImprovementModal(false);
      if (document.getElementById('improvementStatus')) {
        document.getElementById('improvementStatus').textContent = '';
      }
    });
  }

  if (closeBtn) {
    closeBtn.addEventListener('click', () => toggleImprovementModal(false));
  }

  if (selectBtn) {
    selectBtn.addEventListener('click', () => {
      resetImprovementSelection(false);
      startImprovementSelection();
    });
  }

  if (resetBtn) {
    resetBtn.addEventListener('click', () => {
      resetImprovementSelection(true);
    });
  }

  if (screenshotInput) {
    screenshotInput.addEventListener('change', updateScreenshotPreview);
    updateScreenshotPreview();
  }

  modal.addEventListener('click', (event) => {
    if (event.target === modal) {
      toggleImprovementModal(false);
    }
  });

  form.addEventListener('submit', submitImprovementRequest);
}

document.addEventListener('DOMContentLoaded', () => {
  initBranchState();
  initImprovementControls();
});

// Функция loadForm() удалена - приёмка теперь только в разделе receiver/

async function loadAdminDashboard() {
    const dynamicContent = document.getElementById('dynamicContent');
    if (!dynamicContent) {
        return;
    }

    const ensureSystemHealthWidgetsReady = () => {
        if (window.SystemHealthWidgets) {
            return Promise.resolve();
        }

        const systemHealthScript = document.getElementById('systemHealthWidgetsScript');
        if (!systemHealthScript) {
            return Promise.resolve();
        }

        return new Promise((resolve) => {
            const finalize = () => resolve();

            if (systemHealthScript.readyState === 'complete' || systemHealthScript.readyState === 'loaded') {
                resolve();
                return;
            }

            systemHealthScript.addEventListener('load', finalize, { once: true });
            systemHealthScript.addEventListener('error', finalize, { once: true });
        });
    };

    setActiveSection('admin_dashboard');

    dynamicContent.style.display = 'block';
    dynamicContent.innerHTML = `
        <div class="admin-dashboard__loading" style="display:flex;align-items:center;justify-content:center;min-height:60vh;font-size:18px;color:#475569;">
            Загрузка дашборда…
        </div>
    `;

    try {
        const response = await fetch('admin/dashboard.php', { credentials: 'include' });
        if (!response.ok) {
            throw new Error(`Response status: ${response.status}`);
        }

        const html = await response.text();
        dynamicContent.innerHTML = html;

        await ensureSystemHealthWidgetsReady();

        if (typeof window.initializeAdminDashboard === 'function') {
            window.initializeAdminDashboard();
        }
    } catch (error) {
        console.error('Ошибка загрузки дашборда администратора:', error);
        dynamicContent.innerHTML = `
            <div class="admin-dashboard__error" style="display:flex;flex-direction:column;align-items:center;justify-content:center;gap:16px;min-height:60vh;text-align:center;">
                <p style="margin:0;font-size:18px;color:#ef4444;">Не удалось загрузить дашборд администратора.</p>
                <button type="button" onclick="loadAdminDashboard()" style="padding:10px 22px;border-radius:8px;border:none;background:#2563eb;color:#fff;font-size:16px;cursor:pointer;">Повторить</button>
            </div>
        `;
    }
}

async function loadImprovements() {
    const dynamicContent = document.getElementById('dynamicContent');
    if (!dynamicContent) {
        return;
    }

    setActiveSection(IMPROVEMENTS_SECTION_KEY);

    dynamicContent.style.display = 'block';
    dynamicContent.innerHTML = `
        <div class="improvements-empty" style="min-height:200px;padding:18px;border:1px dashed #cbd5e1;border-radius:12px;color:#64748b;display:flex;align-items:center;justify-content:center;">
            Загружаем заявки...
        </div>
    `;

    try {
        const response = await fetch('admin/improvements.php', { credentials: 'include' });
        if (!response.ok) {
            throw new Error(`Response status: ${response.status}`);
        }

        const html = await response.text();
        dynamicContent.innerHTML = html;

        if (typeof window.initializeImprovements === 'function') {
            window.initializeImprovements();
        }
    } catch (error) {
        console.error('Ошибка загрузки раздела "Доработки":', error);
        dynamicContent.innerHTML = `
            <div class="improvements-empty" style="min-height:200px;padding:18px;border:1px dashed #cbd5e1;border-radius:12px;color:#ef4444;display:flex;flex-direction:column;align-items:center;gap:12px;text-align:center;">
                <span>Не удалось загрузить раздел "Доработки".</span>
                <button type="button" onclick="loadImprovements()" style="padding:10px 18px;border-radius:10px;border:none;background:#2563eb;color:#fff;cursor:pointer;">Повторить</button>
            </div>
        `;
    }
}

// Функция для отображения раздела "Таблица"
function loadTable() {
    const dynamicContent = document.getElementById('dynamicContent');
    if (!dynamicContent) return;
    setActiveSection('table');
    dynamicContent.style.display = 'block';
    
    // Проверяем, какая версия таблицы активна (по умолчанию старая)
    const isNewTable = sessionStorage.getItem('tableVersion') === 'new';
    
    if (isNewTable) {
        loadNewTableInterface();
    } else {
        loadOldTableInterface();
    }
}

// Старая таблица
function loadOldTableInterface() {
    const dynamicContent = document.getElementById('dynamicContent');
    dynamicContent.innerHTML = `
        <div class="table-version-switcher">
            <button class="table-switch-btn active" onclick="switchTableVersion('old')" id="switch-old">Старая таблица</button>
            <button class="table-switch-btn" onclick="switchTableVersion('new')" id="switch-new">Новая таблица</button>
        </div>
        <h2>Таблица отправлений</h2>
        <div id="tableContainer"></div>
        <div id="paginationContainer"></div>
        <button class="icon-button" onclick="exportAllDataToExcel()" style="margin-top: 10px;">
            <i class="fas fa-download"></i> Выгрузить в Excel
        </button>
    `;
    fetchDataAndDisplayTable();
}

// Новая таблица
function loadNewTableInterface() {
    const dynamicContent = document.getElementById('dynamicContent');
    dynamicContent.innerHTML = `
        <div class="table-version-switcher">
            <button class="table-switch-btn" onclick="switchTableVersion('old')" id="switch-old">Старая таблица</button>
            <button class="table-switch-btn active" onclick="switchTableVersion('new')" id="switch-new">Новая таблица</button>
        </div>
        <div class="new-table-container">
            <div class="new-table-header">
                <div class="new-table-tabs">
                    <button class="new-table-tab active" id="tab-fbo" onclick="switchNewTableTab('fbo')">FBO</button>
                    <button class="new-table-tab" id="tab-fbs" onclick="switchNewTableTab('fbs')">FBS</button>
                </div>
                <button class="export-btn" onclick="exportNewTableToExcel()">
                    <i class="fas fa-download"></i> Экспорт
                </button>
            </div>
            <div class="new-table-filters">
                <select id="newTableCityFilter" class="filter-select" onchange="loadNewTableData()">
                    <option value="">Все города</option>
                </select>
                <select id="newTablePaymentFilter" class="filter-select" onchange="loadNewTableData()">
                    <option value="">Все типы оплаты</option>
                </select>
                <select id="newTableMarketplaceFilter" class="filter-select" style="display:none;" onchange="loadNewTableData()">
                    <option value="">Все маркетплейсы</option>
                </select>
                <input type="text" id="newTablePhoneFilter" class="filter-input" placeholder="Телефон" style="display:none;" oninput="debounceSearch()">
                <input type="text" id="newTableSearch" class="filter-input search-input" placeholder="Поиск..." oninput="debounceSearch()">
                <input type="date" id="newTableDateFrom" class="filter-input" placeholder="Дата с" onchange="loadNewTableData()">
                <input type="date" id="newTableDateTo" class="filter-input" placeholder="Дата по" onchange="loadNewTableData()">
            </div>
            <div id="newTableContent"></div>
        </div>
    `;
    
    // Инициализируем новую таблицу
    // Ждём немного, чтобы DOM обновился
    setTimeout(() => {
        if (typeof initNewTable === 'function') {
            initNewTable();
        } else {
            console.error('Функция initNewTable не найдена. Убедитесь, что table-new.js загружен.');
        }
    }, 50);
}

// Переключение версии таблицы
function switchTableVersion(version) {
    sessionStorage.setItem('tableVersion', version);
    
    const btnOld = document.getElementById('switch-old');
    const btnNew = document.getElementById('switch-new');
    
    if (btnOld && btnNew) {
        btnOld.classList.toggle('active', version === 'old');
        btnNew.classList.toggle('active', version === 'new');
    }
    
    loadTable();
}

// Debounce для поиска
let searchTimeout;
function debounceSearch() {
    clearTimeout(searchTimeout);
    searchTimeout = setTimeout(() => {
        if (typeof loadNewTableData === 'function') {
            loadNewTableData();
        }
    }, 500);
}
// Выгрузка всех данных таблицы в Excel
function exportAllDataToExcel() {
    fetch('/export_to_excel.php')
        .then(response => {
            if (!response.ok) {
                throw new Error('Network response was not ok');
            }
            return response.blob();
        })
        .then(blob => {
            const url = URL.createObjectURL(blob);
            const link = document.createElement('a');
            link.href = url;
            link.download = 'exported_data.xls';
            document.body.appendChild(link);
            link.click();
            document.body.removeChild(link);
            URL.revokeObjectURL(url);
        })
        .catch(error => {
            console.error('Ошибка при экспорте данных:', error);
            alert('Не удалось выгрузить данные. Попробуйте позже.');
        });
}

// Функция для отображения раздела "Расписание"
function loadChart() {
    const scheduleSection = document.getElementById('scheduleSection');
    if (!scheduleSection) return;

    setActiveSection('schedule');

    document.getElementById('dynamicContent').style.display = 'none';
    const tableSection = document.getElementById('tableSection');
    if (tableSection) tableSection.style.display = 'none';

    scheduleSection.style.display = 'block';

    const scheduleContainer = document.getElementById('scheduleContainer');
    scheduleContainer.innerHTML = '';

    const tableContainer = document.createElement('div');
    tableContainer.id = 'scheduleTable';
    tableContainer.classList.add('schedule-container');
    tableContainer.innerHTML = generateScheduleTable();

    scheduleContainer.appendChild(tableContainer);
}

function generateScheduleTable(weekOffset = 0) {
    const today = new Date();
    today.setDate(today.getDate() + weekOffset * 7);
    const firstDayOfWeek = new Date(today);
    firstDayOfWeek.setDate(today.getDate() - today.getDay() + 1);
    const monthNames = ["янв", "фев", "мар", "апр", "май", "июн", "июл", "авг", "сен", "окт", "ноя", "дек"];
    let tableHTML = `<h2 class="schedule-title">Расписание отправок</h2>`;
    tableHTML += `<table class="schedule-table"><thead><tr>`;
    for (let i = 0; i < 7; i++) {
        const currentDate = new Date(firstDayOfWeek);
        currentDate.setDate(firstDayOfWeek.getDate() + i);
        const dayNames = ['ПН', 'ВТ', 'СР', 'ЧТ', 'ПТ', 'СБ', 'ВС'];
        const dayName = dayNames[i];
        const day = currentDate.getDate();
        const month = monthNames[currentDate.getMonth()];
        tableHTML += `<th>${dayName} <br> ${day} ${month}</th>`;
    }
    tableHTML += `</tr></thead><tbody><tr>`;
    for (let i = 0; i < 7; i++) {
        tableHTML += `<td class="schedule-cell"></td>`;
    }
    tableHTML += `</tr></tbody></table>`;
    tableHTML += `
        <div class="schedule-controls">
            <button onclick="changeWeek(-1)">← Предыдущая неделя</button>
            <button onclick="changeWeek(1)">Следующая неделя →</button>
        </div>
    `;
    return tableHTML;
}

let currentWeekOffset = 0;
function changeWeek(offset) {
    currentWeekOffset += offset;
    const scheduleTable = document.getElementById('scheduleTable');
    if (scheduleTable) {
        scheduleTable.innerHTML = generateScheduleTable(currentWeekOffset);
    }
}

function toggleMobileProfileMenu() {
  const menu = document.getElementById("mobileProfileMenu");
  if (!menu) return;
  menu.classList.toggle("visible");
  menu.classList.toggle("hidden");
}

/**
 * Загружает старую форму приёмки во вторую вкладку.
 * Форма берётся из старого проекта (OLDWORL) и отправляет данные на log_data.php.
 * Вызов происходит только один раз — при первом открытии вкладки.
 */
// Функция loadOldReception() удалена - приёмка теперь только в разделе receiver/
function loadOldReception() {
  const container = document.getElementById('manualReceptionContainer');
  if (!container || container.dataset.loaded) return;
  setActiveSection('reception', 'form');
  container.dataset.loaded = 'true';

  // Форма ручной приёмки
  container.innerHTML = `
    <h3>Ручная приёмка</h3>
    <div id="statusOld"></div>
    <form id="manualReceptionForm" enctype="multipart/form-data">
      <div class="form-group">
        <label for="citySelect">Город отправления:</label>
        <select id="citySelect" name="city" required>
          <option value="">Загрузка...</option>
        </select>
      </div>
      <div class="form-group">
        <label for="warehouseSelect">Склад (направление):</label>
        <select id="warehouseSelect" name="warehouses" disabled required>
          <option value="">Выберите город сначала</option>
        </select>
      </div>
      <div class="form-group" id="dateGroup" style="display:none;">
        <label for="dateSelect">Дата сдачи:</label>
        <select id="dateSelect" name="date"></select>
      </div>

      <!-- Скрытые поля -->
      <input type="hidden" id="scheduleId" name="schedule_id">
      <input type="hidden" id="directionInput" name="direction">
      <input type="hidden" id="dateOfDeliveryInput" name="date_of_delivery">

      <div class="form-group">
        <label for="ipInput">ИП:</label>
        <input type="text" id="ipInput" name="ip" required>
      </div>
      <div class="form-group">
        <label for="commentInput">Комментарий:</label>
        <textarea id="commentInput" name="comment" rows="3"></textarea>
      </div>

      <div class="form-group">
        <label for="senderPhone">Телефон отправителя:</label>
        <input type="tel" id="senderPhone" name="sender" pattern="[0-9]{10,15}" required>
      </div>

      <div class="form-group">
        <label for="shipmentType">Тип отправки:</label>
        <select id="shipmentType" name="packaging_type" required>
          <option value="">Выберите тип</option>
          <option value="Box">Короба</option>
          <option value="Pallet">Паллеты</option>
        </select>
      </div>

      <div class="form-group">
        <label for="boxes">Количество мест/паллет:</label>
        <input type="number" id="boxes" name="boxes" min="1" required>
      </div>

      <div class="form-group">
        <label for="paymentAmount">Сумма оплаты (₽):</label>
        <input type="number" id="paymentAmount" name="payment"
               step="0.01" min="0" inputmode="decimal" required>
      </div>

      <div class="form-group">
        <label for="discountPerBox">Скидка за короб (₽):</label>
        <input type="number" id="discountPerBox" name="discount_per_box"
               step="0.01" min="0" inputmode="decimal">
        <small style="opacity:.8;">Укажите размер скидки за один короб</small>
      </div>

      <div class="form-group">
        <label for="paymentType">Способ оплаты:</label>
        <select id="paymentType" name="payment_type" required>
          <option value="">Выберите способ оплаты</option>
          <option value="Наличные">Наличные</option>
          <option value="Онлайн(СБП)">Онлайн(СБП)</option>
          <option value="Долг">Долг</option>
        </select>
      </div>

      <div class="form-group" id="qrImage" style="display:none;">
        <img id="qrPreview" alt="QR code preview">
      </div>

      <!-- Фото: галерея + камера (оба как photos[]) -->
      <div class="form-group">
        <label>Фотографии:</label>
        <div style="display:flex; gap:8px; flex-wrap:wrap;">
          <button type="button" id="btnPickGallery">📁 Выбрать из галереи</button>
          <button type="button" id="btnTakePhoto">📷 Сделать фото</button>
          <span id="photoHint" style="opacity:.7;">(можно и выбрать, и сфотографировать)</span>
        </div>
        <input type="file" id="fileGallery" name="photos[]" accept="image/*" multiple style="display:none">
        <input type="file" id="fileCamera"  name="photos[]" accept="image/*" capture="environment" style="display:none">
        <div id="photoCounter" style="margin-top:6px; font-size:.9em; opacity:.8;"></div>
      </div>

      <button type="submit">Отправить заявку</button>
    </form>
  `;

  // --- Тарифы ---
  let tariffsData = {};
  const tariffsUrl = new URL('tariffs/fetch_tariffs.php', window.location.origin);
  fetch(tariffsUrl)
    .then(res => res.json())
    .then(data => { if (data.success) tariffsData = data.data || {}; })
    .catch(err => console.error('Ошибка загрузки тарифов:', err));

  // --- Города ---
  fetch('filter_options.php?action=all_cities')
    .then(res => res.json())
    .then(data => {
      const citySelect = document.getElementById('citySelect');
      const cities = Array.isArray(data) ? data : (data && data.cities ? data.cities : []);
      citySelect.innerHTML = '<option value="">Выберите город</option>';
      cities.forEach(city => {
        const opt = document.createElement('option');
        opt.value = city;
        opt.textContent = city;
        citySelect.appendChild(opt);
      });
      // applyBranchDefaultsToManualReception удалена - приёмка теперь только в разделе receiver/
    })
    .catch(err => {
      console.error('Ошибка загрузки городов:', err);
      document.getElementById('citySelect').innerHTML = '<option value="">Ошибка загрузки</option>';
    });

  // --- Ручной ввод суммы ---
  const sumField = document.getElementById('paymentAmount');
  const discountField = document.getElementById('discountPerBox');
  sumField.addEventListener('input', () => {
    if (sumField.value === '') delete sumField.dataset.manual;
    else sumField.dataset.manual = '1';
  });
  if (discountField) {
    discountField.addEventListener('input', () => {
      delete sumField.dataset.manual;
      updateCost({ force: true });
    });
    discountField.addEventListener('change', updateCost);
  }

  // --- Фото ---
  const fileGallery = document.getElementById('fileGallery');
  const fileCamera  = document.getElementById('fileCamera');
  const btnPickGallery = document.getElementById('btnPickGallery');
  const btnTakePhoto   = document.getElementById('btnTakePhoto');
  const photoCounter   = document.getElementById('photoCounter');

  btnPickGallery.addEventListener('click', () => fileGallery.click());
  btnTakePhoto.addEventListener('click',   () => fileCamera.click());

  function updatePhotoCounter() {
    const count = (fileGallery.files?.length || 0) + (fileCamera.files?.length || 0);
    photoCounter.textContent = count ? `Выбрано файлов: ${count}` : '';
  }
  fileGallery.addEventListener('change', updatePhotoCounter);
  fileCamera.addEventListener('change',  updatePhotoCounter);

  // --- Кэш расписаний ---
  let schedulesCache = [];

  // Выбор города
  document.getElementById('citySelect').addEventListener('change', function () {
    const city = this.value;
    const warehouseSelect = document.getElementById('warehouseSelect');
    const dateSelect = document.getElementById('dateSelect');
    const dateGroup = document.getElementById('dateGroup');

    warehouseSelect.innerHTML = '';
    dateSelect.innerHTML = '';
    document.getElementById('scheduleId').value = '';
    document.getElementById('directionInput').value = '';
    document.getElementById('dateOfDeliveryInput').value = '';

    sumField.value = '';
    delete sumField.dataset.manual;

    if (!city) {
      warehouseSelect.disabled = true;
      dateGroup.style.display = 'none';
      return;
    }

    fetch('schedule.php?archived=0&city=' + encodeURIComponent(city))
      .then(res => res.json())
      .then(data => {
        const schedules = Array.isArray(data) ? data : [];
        const today = new Date(); today.setHours(0,0,0,0);

        schedulesCache = schedules.filter(s => {
          const d = new Date(s.accept_date); d.setHours(0,0,0,0);
          return d >= today;
        });

        if (schedulesCache.length === 0) {
          warehouseSelect.innerHTML = '<option value="">Нет доступных складов</option>';
          warehouseSelect.disabled = true;
          dateGroup.style.display = 'none';
          return;
        }

        const warehouses = [...new Set(schedulesCache.map(s => s.warehouses))];
        warehouseSelect.innerHTML = '<option value="">Выберите склад</option>';
        warehouses.forEach(w => {
          const opt = document.createElement('option');
          opt.value = w;
          opt.textContent = w;
          warehouseSelect.appendChild(opt);
        });
        warehouseSelect.disabled = false;
        dateGroup.style.display = 'none';
      })
      .catch(err => {
        console.error('Ошибка загрузки расписания:', err);
        warehouseSelect.innerHTML = '<option value="">Ошибка загрузки</option>';
        warehouseSelect.disabled = true;
        dateGroup.style.display = 'none';
      });
  });

  // Выбор склада
  document.getElementById('warehouseSelect').addEventListener('change', function () {
    const city = document.getElementById('citySelect').value;
    const warehouse = this.value;
    const dateSelect = document.getElementById('dateSelect');
    const dateGroup = document.getElementById('dateGroup');

    document.getElementById('scheduleId').value = '';
    document.getElementById('directionInput').value = warehouse;
    document.getElementById('dateOfDeliveryInput').value = '';

    sumField.value = '';
    delete sumField.dataset.manual;

    if (!warehouse) {
      dateGroup.style.display = 'none';
      updateCost();
      return;
    }

    const today = new Date(); today.setHours(0,0,0,0);
    const filtered = schedulesCache.filter(
      s => s.city === city && s.warehouses === warehouse && new Date(s.accept_date) >= today
    );

    if (!filtered || filtered.length === 0) {
      dateGroup.style.display = 'none';
      updateCost();
      return;
    }

    const dates = [...new Set(filtered.map(s => s.accept_date))];
    if (dates.length <= 1) {
      dateGroup.style.display = 'none';
      document.getElementById('scheduleId').value = filtered[0].id;
      document.getElementById('dateOfDeliveryInput').value = filtered[0].accept_date;
      updateCost();
    } else {
      dateGroup.style.display = 'block';
      dateSelect.innerHTML = '<option value="">Выберите дату</option>';
      dates.forEach(d => {
        const opt = document.createElement('option');
        opt.value = d;
        opt.textContent = d;
        dateSelect.appendChild(opt);
      });
      updateCost();
    }
  });

  // Выбор даты
  document.getElementById('dateSelect').addEventListener('change', function () {
    const city      = document.getElementById('citySelect').value;
    const warehouse = document.getElementById('warehouseSelect').value;
    const date      = this.value;
    const schedule = schedulesCache.find(s =>
      s.city === city && s.warehouses === warehouse && s.accept_date === date
    );
    document.getElementById('scheduleId').value = schedule ? schedule.id : '';
    document.getElementById('dateOfDeliveryInput').value = date || '';
    updateCost();
  });

  // Показ/скрытие QR
  document.getElementById('paymentType').addEventListener('change', function () {
    const qrImage = document.getElementById('qrImage');
    const qrPreview = document.getElementById('qrPreview');
    if (this.value === 'Онлайн(СБП)') {
      qrImage.style.display = 'block';
      qrPreview.src = './QR/1IP.jpg';
    } else {
      qrImage.style.display = 'none';
      qrPreview.src = '';
    }
  });

  // Расчёт суммы (не перезаписывает ручной ввод)
  function updateCost({ force = false } = {}) {
    const city      = document.getElementById('citySelect').value;
    const warehouse = document.getElementById('warehouseSelect').value;
    const type      = document.getElementById('shipmentType').value;
    const qty       = parseInt(document.getElementById('boxes').value, 10) || 0;
    const discount  = discountField ? parseFloat(discountField.value) : NaN;

    if (!force && sumField.dataset.manual === '1') return;

    let value = '';

    if (tariffsData[city] && tariffsData[city][warehouse] && qty > 0) {
      const prices = tariffsData[city][warehouse];
      const pricePerUnit =
        type === 'Box'    ? prices.box_price   :
        type === 'Pallet' ? prices.pallet_price : null;

      if (pricePerUnit != null) {
        const hasDiscount = Number.isFinite(discount);
        const effectiveUnitPrice = hasDiscount
          ? Math.max(pricePerUnit - discount, 0)
          : pricePerUnit;
        value = (qty * effectiveUnitPrice).toFixed(2);
      }
    }

    sumField.value = value;
    if (value !== '') delete sumField.dataset.manual;
  }

  document.getElementById('shipmentType').addEventListener('change', updateCost);
  document.getElementById('boxes').addEventListener('input', updateCost);

  // ОТПРАВКА ФОРМЫ: собираем FormData ВРУЧНУЮ и склеиваем файлы
  document.getElementById('manualReceptionForm').addEventListener('submit', async function (e) {
    e.preventDefault();

    const statusEl  = document.getElementById('statusOld');
    const submitBtn = this.querySelector('button[type="submit"]');
    const cityField = document.getElementById('citySelect');
    const selectedCity = cityField ? cityField.value.trim() : '';

    submitBtn.disabled = true;
    submitBtn.style.backgroundColor = '#ccc';
    submitBtn.textContent = 'Создание...';

    if (!selectedCity) {
      statusEl.textContent = 'Пожалуйста, выберите город отправления.';
      statusEl.style.color = 'red';
      submitBtn.disabled = false;
      submitBtn.style.backgroundColor = '';
      submitBtn.textContent = 'Отправить заявку';
      cityField?.focus();
      return;
    }

    // Собираем FormData вручную: поля формы + оба FileList в один массив.
    const fd = new FormData();

    // Текстовые поля
    fd.append('city',               selectedCity);
    fd.append('warehouses',         document.getElementById('warehouseSelect').value || '');
    fd.append('date',               document.getElementById('dateSelect').value || '');
    fd.append('schedule_id',        document.getElementById('scheduleId').value || '');
    fd.append('direction',          document.getElementById('directionInput').value || '');
    fd.append('date_of_delivery',   document.getElementById('dateOfDeliveryInput').value || '');
    fd.append('sender',             document.getElementById('senderPhone').value || '');
    fd.append('packaging_type',     document.getElementById('shipmentType').value || '');
    fd.append('boxes',              document.getElementById('boxes').value || '');
    fd.append('discount_per_box',   document.getElementById('discountPerBox').value || '');
    fd.append('payment',            document.getElementById('paymentAmount').value || '');
    fd.append('payment_type',       document.getElementById('paymentType').value || '');
    fd.append('ip',                 document.getElementById('ipInput').value || '');
    fd.append('comment',            document.getElementById('commentInput').value || '');

    // Файлы: склеиваем галерею и камеру
    const allFiles = [];
    if (fileGallery.files && fileGallery.files.length) {
      for (const f of fileGallery.files) allFiles.push(f);
    }
    if (fileCamera.files && fileCamera.files.length) {
      for (const f of fileCamera.files) allFiles.push(f);
    }

    // Отправляем под ДВУМЯ именами — для совместимости со старым сервером:
    // 1) photos[] — как новая логика
    // 2) photo[]  — на случай, если сервер ждёт старое имя
    for (const f of allFiles) {
      fd.append('photos[]', f, f.name);
      fd.append('photo[]',  f, f.name);
    }

    try {
      const res = await fetch('log_data.php', { method: 'POST', body: fd });
      const result = await res.json();

      if (result.status === 'success') {
        const branchDetails = getCurrentBranchDetails();
        const branchDisplayName = branchDetails.displayName;

        statusEl.textContent = `✅ Заявка успешно создана. Готовим печать для филиала «${branchDisplayName}».`;
        statusEl.style.color = 'green';

        window.lastReceptionData = {
          city:              document.getElementById('citySelect').value || '',
          warehouse:         document.getElementById('directionInput').value || '',
          acceptDate:        new Date().toISOString().split('T')[0],
          deliveryDate:      document.getElementById('dateOfDeliveryInput').value || '',
          boxCount:          document.getElementById('boxes').value || 1,
          phone:             document.getElementById('senderPhone').value || '',
          company:           '',
          branchCode:        branchDetails.code || '',
          branchName:        branchDetails.name || '',
          branchPrintTitle:  branchDetails.printTitle || '',
          branchDisplayName: branchDisplayName,
        };

        this.reset();
        document.getElementById('warehouseSelect').disabled = true;
        document.getElementById('dateGroup').style.display = 'none';
        delete document.getElementById('paymentAmount').dataset.manual;
        photoCounter.textContent = '';

        submitBtn.disabled = false;
        submitBtn.style.backgroundColor = '';
        submitBtn.textContent = 'Отправить заявку';

        ensureReceptionPrintControls(statusEl);
        await attemptReceptionPrint(statusEl);
      } else {
        statusEl.textContent = `Ошибка: ${result.message}`;
        statusEl.style.color = 'red';
        submitBtn.disabled = false;
        submitBtn.style.backgroundColor = '';
        submitBtn.textContent = 'Отправить заявку';
      }
    } catch (err) {
      statusEl.textContent = 'Ошибка отправки заявки';
      statusEl.style.color = 'red';
      submitBtn.disabled = false;
      submitBtn.style.backgroundColor = '';
      submitBtn.textContent = 'Отправить заявку';
    }
  });
}

async function attemptReceptionPrint(statusEl) {
  if (typeof printReceptionPdf !== 'function') {
    console.error('printReceptionPdf не найден. Проверьте, что подключили reception_pdf.js.');
    return;
  }

  const { displayName } = getCurrentBranchDetails();

  statusEl.textContent = `🖨 Отправляем акт на печать в филиал «${displayName}»…`;
  statusEl.style.color = '#1a73e8';

  try {
    const { success, message } = await printReceptionPdf({ downloadOnFail: true, source: 'manual_reception' });
    if (success) {
      statusEl.textContent = `✅ Заявка успешно создана и отправлена на печать в филиал «${displayName}».`;
      statusEl.style.color = 'green';
    } else {
      const reason = message || 'неизвестная ошибка';
      statusEl.textContent = `⚠️ Заявка создана, но не удалось отправить на печать в филиал «${displayName}»: ${reason}. PDF сохранён автоматически.`;
      statusEl.style.color = '#d98c00';
    }
  } catch (error) {
    statusEl.textContent = `⚠️ Заявка создана, но произошла ошибка при печати для филиала «${displayName}». PDF сохранён автоматически.`;
    statusEl.style.color = '#d98c00';
    console.error('Ошибка печати акта приёмки:', error);
  }
}

function ensureReceptionPrintControls(statusEl) {
  const branchDetails = getCurrentBranchDetails();
  const branchDisplayName = branchDetails.displayName;

  let printBtn = document.getElementById('receptionPrintActionBtn');
  if (!printBtn) {
    printBtn = document.createElement('button');
    printBtn.id = 'receptionPrintActionBtn';
    printBtn.type = 'button';
    printBtn.style.marginLeft = '10px';
    printBtn.addEventListener('click', async () => {
      await handleManualReceptionPrint(statusEl, printBtn);
    });
    statusEl.after(printBtn);
  }
  printBtn.disabled = false;
  printBtn.textContent = '🖨 Распечатать акт';
  printBtn.title = `Отправить акт на печать в филиал «${branchDisplayName}»`;

  let downloadBtn = document.getElementById('receptionDownloadBtn');
  if (!downloadBtn) {
    downloadBtn = document.createElement('button');
    downloadBtn.id = 'receptionDownloadBtn';
    downloadBtn.type = 'button';
    downloadBtn.style.marginLeft = '10px';
    downloadBtn.addEventListener('click', () => {
      if (typeof downloadReceptionPdf === 'function') {
        downloadReceptionPdf();
      } else {
        console.error('downloadReceptionPdf не найден. Проверьте, что подключили reception_pdf.js.');
      }
    });
    const anchor = document.getElementById('receptionPrintActionBtn') || statusEl;
    anchor.after(downloadBtn);
  }
  downloadBtn.textContent = '📄 Скачать PDF';
  downloadBtn.title = `Скачать PDF акта приёмки для филиала «${branchDisplayName}»`;
}

async function handleManualReceptionPrint(statusEl, triggerBtn) {
  if (typeof printReceptionPdf !== 'function') {
    console.error('printReceptionPdf не найден. Проверьте, что подключили reception_pdf.js.');
    return;
  }

  const { displayName } = getCurrentBranchDetails();

  if (triggerBtn) {
    triggerBtn.disabled = true;
    triggerBtn.textContent = '🖨 Отправка…';
  }

  statusEl.textContent = `🖨 Отправляем акт на печать в филиал «${displayName}»…`;
  statusEl.style.color = '#1a73e8';

  try {
    const { success, message } = await printReceptionPdf({ downloadOnFail: true, source: 'manual_reception' });
    if (success) {
      statusEl.textContent = `✅ Акт отправлен на печать в филиал «${displayName}».`;
      statusEl.style.color = 'green';
    } else {
      const reason = message || 'неизвестная ошибка';
      statusEl.textContent = `⚠️ Не удалось отправить акт на печать в филиал «${displayName}»: ${reason}. PDF сохранён автоматически.`;
      statusEl.style.color = '#d98c00';
    }
  } catch (error) {
    statusEl.textContent = `⚠️ Произошла ошибка при отправке акта на печать в филиал «${displayName}». PDF сохранён автоматически.`;
    statusEl.style.color = '#d98c00';
    console.error('Ошибка печати акта приёмки:', error);
  } finally {
    if (triggerBtn) {
      triggerBtn.disabled = false;
      triggerBtn.textContent = '🖨 Распечатать акт';
      triggerBtn.title = `Отправить акт на печать в филиал «${displayName}»`;
    }
  }
}

 