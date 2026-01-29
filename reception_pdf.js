/**
 * reception_pdf.js
 *
 * Генерация и скачивание PDF‑файла для ручной приёмки по образцу FBS.
 * Ожидает, что в window.lastReceptionData записаны поля:
 *   - city         — город отправления
 *   - warehouse    — направление/склад (берётся из hidden‑поля directionInput)
 *   - acceptDate   — дата приёмки (обычно текущая дата)
 *   - deliveryDate — дата сдачи, выбранная в форме
 *   - boxCount     — количество коробок
 */

;(function() {
  function buildDocDefinition() {
    const data         = window.lastReceptionData || {};
    const city         = data.city        || '';
    const warehouse    = data.warehouse   || '';
    const acceptDate   = data.acceptDate  || '';
    const deliveryDate = data.deliveryDate|| '';
    const boxCount     = parseInt(data.boxCount, 10) || 1;
    const type         = data.type        || '';
    const phone        = data.phone       || '';

    const itemLabel = type === 'Pallet' ? 'Паллета' : 'Короб';

    function formatDate(dateString) {
      if (!dateString) return '';
      const parts = dateString.split('-');
      return parts[2] + '.' + parts[1] + '.' + parts[0];
    }

    const formattedAcceptDate   = formatDate(acceptDate);
    const formattedDeliveryDate = formatDate(deliveryDate);

    const content = [];
    for (let i = 1; i <= boxCount; i++) {
      content.push(
        { text: city,      fontSize: 28, margin: [0, 0, 0, 0] },
        { text: warehouse, fontSize: 28, margin: [0, 0, 0, 0] },
        { text: 'Дата:' + formattedAcceptDate + '-' + formattedDeliveryDate, fontSize: 22, margin: [0, 0, 0, 0] },
        { text: 'Телефон: ' + phone, fontSize: 20, margin: [0, 0, 0, 0] },
        { text: itemLabel + ': ' + i + ' из ' + boxCount + ' Р', fontSize: 20, margin: [0, 0, 0, 0] },
        { text: 'FFIDEAL.ru', fontSize: 20, alignment: 'center', margin: [0, 0, 0, 0] }
      );
      if (i < boxCount) {
        content.push({ text: '', pageBreak: 'after' });
      }
    }

    return {
      pageSize: { width: 340, height: 212 },
      pageMargins: [0, 0, 0, 0],
      defaultStyle: { font: 'Roboto' },
      content: content,
      footer: function(currentPage, pageCount) {
        return {
          text: currentPage + '/' + pageCount,
          alignment: 'center',
          fontSize: 14,
          margin: [0, 0, 0, 0]
        };
      }
    };
  }

  function buildFileName() {
    return 'reception_labels_' + Date.now() + '.pdf';
  }

  function getPdfBlob() {
    return new Promise((resolve, reject) => {
      try {
        const docDefinition = buildDocDefinition();
        pdfMake.createPdf(docDefinition).getBlob(function(blob) {
          resolve({ blob, fileName: buildFileName() });
        });
      } catch (err) {
        reject(err);
      }
    });
  }

  function downloadBlob(blob, fileName) {
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download = fileName;
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
    setTimeout(() => URL.revokeObjectURL(url), 0);
  }

  async function downloadReceptionPdf() {
    const { blob, fileName } = await getPdfBlob();
    downloadBlob(blob, fileName);
  }

  async function printReceptionPdf(options = {}) {
    const { downloadOnFail = false, source = 'manual_reception' } = options;
    const { blob, fileName } = await getPdfBlob();

    const formData = new FormData();
    formData.append('file', blob, fileName);

    const branch = window.currentBranch;
    const lastReception = window.lastReceptionData || {};
    const branchCode = (branch && typeof branch === 'object' && branch.code)
      ? branch.code
      : (typeof branch === 'string' && branch)
        ? branch
        : (lastReception.branchCode || '');
    const normalizedBranch = typeof branchCode === 'string' ? branchCode.trim() : '';
    if (normalizedBranch) {
      formData.append('branch', normalizedBranch);
    }

    if (source) {
      formData.append('source', source);
    }

    try {
      const response = await fetch('/queue_print.php', {
        method: 'POST',
        credentials: 'include',
        body: formData,
      });
      const data = await response.json().catch(() => null);

      const success = response.ok && data && data.success;
      let message = '';

      if (!success) {
        const rawMessage = data && data.message
          ? data.message
          : (!response.ok
            ? (response.status === 401 ? 'Не авторизован' : response.statusText || 'Сервер печати недоступен')
            : 'Неизвестная ошибка печати');
        message = normalizePrinterError(rawMessage);
      }

      if (!success && downloadOnFail) {
        downloadBlob(blob, fileName);
      }

      return { success, message };
    } catch (error) {
      if (downloadOnFail) {
        downloadBlob(blob, fileName);
      }
      const errMessage = error && error.message ? error.message : 'Не удалось подключиться к серверу печати';
      return { success: false, message: normalizePrinterError(errMessage) };
    }
  }

  window.downloadReceptionPdf = downloadReceptionPdf;
  window.printReceptionPdf = printReceptionPdf;
})();

function normalizePrinterError(message) {
  if (!message) {
    return '';
  }

  const trimmed = String(message).trim();
  const lower = trimmed.toLowerCase();

  if (lower.includes('не авторизован') || lower.includes('доступ запрещ')) {
    return 'Недостаточно прав для печати. Обратитесь к администратору.';
  }

  if (lower.includes('could not resolve host') || lower.includes('printer-host')) {
    return 'Сервер печати не настроен: указан недоступный адрес. Проверьте print_config.php.';
  }

  if (lower.includes('failed to connect') || lower.includes('connection refused') || lower.includes('timed out')) {
    return 'Не удалось связаться с сервером печати. Убедитесь, что запущен printer_server.py и открыт нужный порт.';
  }

  return trimmed;
}