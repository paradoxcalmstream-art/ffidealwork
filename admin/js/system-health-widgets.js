/**
 * System Health Widgets (Remastered UI)
 * Отвечает за красивую отрисовку состояния системы в админке.
 */

document.addEventListener('DOMContentLoaded', () => {
    // Ищем контейнер для виджетов (поддерживаем и старый, и новый дашборд)
    const container = document.querySelector('[data-role="system-health-widgets"]');
    if (!container) return; // Если виджета нет на странице, уходим

    // Запускаем загрузку
    fetchSystemHealth(container);
});

async function fetchSystemHealth(container) {
    try {
        container.innerHTML = '<div class="text-muted"><i class="fas fa-spinner fa-spin"></i> Сканирование системы...</div>';

        // Запрос к API (мы его починили на прошлом шаге)
        const response = await fetch('/api/get_system_health.php');
        
        // Проверяем, что это JSON, а не HTML-ошибка
        const contentType = response.headers.get("content-type");
        if (!contentType || !contentType.includes("application/json")) {
            throw new Error("Сервер вернул не JSON (возможно, ошибка PHP)");
        }

        const json = await response.json();

        if (!json.success) {
            throw new Error(json.message || 'Неизвестная ошибка API');
        }

        // === РЕНДЕРИНГ (РИСУЕМ КРАСОТУ) ===
        renderWidgets(container, json.data);

    } catch (error) {
        console.error('Health Widget Error:', error);
        container.innerHTML = `
            <div class="alert alert-danger" style="color: var(--danger); background: #fee2e2; padding: 15px; border-radius: 8px;">
                <strong><i class="fas fa-exclamation-triangle"></i> Ошибка мониторинга:</strong><br>
                ${error.message}
            </div>
        `;
    }
}

function renderWidgets(container, data) {
    container.innerHTML = ''; // Очищаем лоадер

    // 1. Блок ОШИБОК (Самое важное)
    const errors = data.unread_errors || { count: 0 };
    const errorCard = document.createElement('div');
    // Если ошибок 0 — карта зеленая/белая. Если есть — красная.
    const hasErrors = errors.count > 0;
    
    errorCard.className = `stat-card ${hasErrors ? 'border-danger' : ''}`;
    errorCard.style.borderLeft = hasErrors ? '4px solid var(--danger)' : '4px solid var(--success)';
    
    errorCard.innerHTML = `
        <div class="stat-label">Системные ошибки</div>
        <div class="stat-value" style="color: ${hasErrors ? 'var(--danger)' : 'var(--text-primary)'}">
            ${errors.count}
        </div>
        <div class="stat-change">
            ${hasErrors 
                ? `<span style="color:var(--danger)"><i class="fas fa-bug"></i> Требует внимания!</span>` 
                : `<span style="color:var(--success)"><i class="fas fa-check-circle"></i> Система стабильна</span>`
            }
        </div>
        ${hasErrors ? `<div style="margin-top:10px; font-size:12px; color:#666;">Последняя: ${formatDate(errors.last_error_at)}</div>` : ''}
    `;
    container.appendChild(errorCard);


    // 2. Блок УВЕДОМЛЕНИЙ (По категориям)
    const notifs = data.notifications_by_direction || [];
    const notifCard = document.createElement('div');
    notifCard.className = 'stat-card';
    
    let notifHtml = `<div class="stat-label" style="margin-bottom:10px;">Очередь уведомлений</div>`;
    
    if (notifs.length === 0) {
        notifHtml += `<div class="text-muted" style="font-size:13px;">Очередь пуста</div>`;
    } else {
        notifHtml += `<div style="display:flex; flex-direction:column; gap:8px;">`;
        notifs.forEach(n => {
            notifHtml += `
                <div style="display:flex; justify-content:space-between; align-items:center; font-size:13px; border-bottom:1px solid #eee; padding-bottom:4px;">
                    <span>${translateDirection(n.direction)}</span>
                    <span class="badge ${n.unread > 50 ? 'badge-danger' : 'badge-warning'}">${n.unread}</span>
                </div>
            `;
        });
        notifHtml += `</div>`;
    }
    notifCard.innerHTML = notifHtml;
    container.appendChild(notifCard);


    // 3. Блок ФОНОВЫХ ЗАДАЧ (Background Tasks)
    const tasks = data.background_tasks || [];
    const taskCard = document.createElement('div');
    taskCard.className = 'stat-card';
    taskCard.style.gridColumn = "1 / -1"; // Растянуть на всю ширину (если сетка позволяет)

    let taskHtml = `<div class="stat-label" style="margin-bottom:10px;">Фоновые процессы (Cron)</div>`;
    
    if (tasks.length === 0) {
        taskHtml += `<div class="text-muted" style="font-size:13px;">Нет активных задач</div>`;
    } else {
        taskHtml += `<table class="data-table" style="font-size:12px;">
            <thead>
                <tr style="background:#f8fafc; text-align:left;">
                    <th style="padding:6px;">Задача</th>
                    <th style="padding:6px;">Статус</th>
                    <th style="padding:6px;">Последний запуск</th>
                </tr>
            </thead>
            <tbody>`;
            
        tasks.forEach(t => {
            const isError = t.last_status === 'error';
            const statusColor = isError ? 'badge-danger' : 'badge-success';
            const statusIcon = isError ? '<i class="fas fa-times"></i>' : '<i class="fas fa-check"></i>';
            
            taskHtml += `
                <tr>
                    <td style="padding:6px;"><b>${t.task_name || t.task_code}</b></td>
                    <td style="padding:6px;"><span class="badge ${statusColor}">${statusIcon} ${t.last_status}</span></td>
                    <td style="padding:6px;">${formatDate(t.last_run_finished_at)}</td>
                </tr>
            `;
        });
        taskHtml += `</tbody></table>`;
    }
    
    taskCard.innerHTML = taskHtml;
    container.appendChild(taskCard);
}

// Вспомогательные функции
function formatDate(dateString) {
    if (!dateString) return '—';
    const date = new Date(dateString);
    return date.toLocaleString('ru-RU', { hour: '2-digit', minute: '2-digit', day: 'numeric', month: 'short' });
}

function translateDirection(code) {
    const map = {
        'telegram': '<i class="fab fa-telegram" style="color:#0088cc"></i> Telegram',
        'email': '<i class="fas fa-envelope" style="color:#f59e0b"></i> Email',
        'sms': '<i class="fas fa-sms" style="color:#10b981"></i> SMS',
        'general': 'Общие'
    };
    return map[code] || code;
}