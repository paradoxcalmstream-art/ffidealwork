<?php
require_once __DIR__ . '/../session_init.php';
require_once __DIR__ . '/../auth_helper.php';

requireRole(['admin', 'manager']);

header('Content-Type: text/html; charset=utf-8');
?>
<style>
.admin-dashboard {
    background: #ffffff;
    border-radius: 16px;
    box-shadow: 0 12px 32px rgba(15, 23, 42, 0.12);
    padding: 24px;
    display: flex;
    flex-direction: column;
    gap: 24px;
    color: #0f172a;
}

.admin-dashboard__header {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 16px;
}

.admin-dashboard__title h1 {
    margin: 0;
    font-size: 24px;
    font-weight: 600;
}

.admin-dashboard__title p {
    margin: 8px 0 0;
    color: #64748b;
    font-size: 14px;
}

.admin-dashboard__actions {
    display: flex;
    gap: 12px;
    align-items: center;
}

.admin-dashboard__refresh {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    border: none;
    background: #2563eb;
    color: #ffffff;
    border-radius: 10px;
    padding: 10px 18px;
    font-size: 14px;
    cursor: pointer;
    transition: background 0.2s ease;
}

.admin-dashboard__refresh:hover,
.admin-dashboard__refresh:focus {
    background: #1d4ed8;
}

.admin-dashboard__tabs {
    display: flex;
    gap: 8px;
    border-bottom: 1px solid #e2e8f0;
    padding-bottom: 4px;
}

.admin-dashboard__tab {
    border: none;
    background: transparent;
    padding: 10px 16px;
    border-radius: 999px;
    font-size: 14px;
    color: #475569;
    cursor: pointer;
    transition: background 0.2s ease, color 0.2s ease;
}

.admin-dashboard__tab--active {
    background: #1d4ed8;
    color: #ffffff;
    box-shadow: 0 10px 20px rgba(37, 99, 235, 0.25);
}

.admin-dashboard__panels {
    display: flex;
    flex-direction: column;
    gap: 24px;
}

.admin-dashboard__panel {
    display: none;
    flex-direction: column;
    gap: 24px;
}

.admin-dashboard__panel--active {
    display: flex;
}

.admin-dashboard__metrics-grid {
    display: grid;
    gap: 16px;
    grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
}

.admin-dashboard__metric {
    background: #f8fafc;
    border-radius: 14px;
    padding: 16px;
    display: flex;
    flex-direction: column;
    gap: 6px;
}

.admin-dashboard__metric-label {
    font-size: 13px;
    color: #64748b;
}

.admin-dashboard__metric-value {
    font-size: 24px;
    font-weight: 600;
}

.admin-dashboard__metric-change {
    font-size: 13px;
    display: inline-flex;
    align-items: center;
    gap: 6px;
    color: #64748b;
}

.admin-dashboard__metric-change--positive {
    color: #16a34a;
}

.admin-dashboard__metric-change--negative {
    color: #dc2626;
}

.admin-dashboard__metric-note {
    font-size: 12px;
    color: #94a3b8;
}

.admin-dashboard__metric-rows {
    display: flex;
    flex-direction: column;
    gap: 6px;
}

.admin-dashboard__metric-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    font-size: 14px;
}

.admin-dashboard__metric-row-value {
    display: inline-flex;
    align-items: center;
    gap: 8px;
}

.admin-dashboard__summary-meta {
    display: flex;
    flex-wrap: wrap;
    gap: 12px;
    font-size: 13px;
    color: #64748b;
}

.admin-dashboard__muted[data-state='loading'] {
    color: #1d4ed8;
}

.admin-dashboard__muted[data-state='error'] {
    color: #dc2626;
}

.admin-dashboard__muted[data-state='success'] {
    color: #16a34a;
}

.system-health-widgets__grid {
    display: grid;
    gap: 16px;
    grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
}

.system-health-widget {
    background: #f8fafc;
    border-radius: 14px;
    padding: 16px;
    display: flex;
    flex-direction: column;
    gap: 12px;
    min-height: 140px;
}

.system-health-widget__header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
}

.system-health-widget__title {
    font-size: 15px;
    font-weight: 600;
    color: #1e293b;
}

.system-health-widget__indicator {
    width: 12px;
    height: 12px;
    border-radius: 50%;
    background: #cbd5f5;
    box-shadow: inset 0 0 0 1px rgba(15, 23, 42, 0.08);
}

.system-health-widget__indicator--ok {
    background: #22c55e;
}

.system-health-widget__indicator--warning {
    background: #facc15;
}

.system-health-widget__indicator--critical {
    background: #ef4444;
}

.system-health-widget__value {
    font-size: 32px;
    font-weight: 600;
    color: #0f172a;
}

.system-health-widget__meta {
    font-size: 13px;
    color: #64748b;
}

.system-health-widget__list {
    list-style: none;
    margin: 0;
    padding: 0;
    display: flex;
    flex-direction: column;
    gap: 12px;
}

.system-health-widget__list-item {
    display: flex;
    align-items: center;
    gap: 12px;
    justify-content: space-between;
    flex-wrap: wrap;
}

.system-health-widget__list-item--stacked {
    flex-direction: column;
    align-items: flex-start;
    gap: 8px;
}

.system-health-widget__list-title {
    font-weight: 600;
    color: #1e293b;
}

.system-health-widget__list-row {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    align-items: center;
}

.system-health-widget__list-label {
    font-weight: 500;
    color: #1f2937;
}

.system-health-widget__list-meta {
    font-size: 12px;
    color: #64748b;
}

.system-health-widget__list-empty {
    font-size: 13px;
    color: #94a3b8;
}

.system-health-widget__badge {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 32px;
    padding: 4px 10px;
    border-radius: 999px;
    font-size: 12px;
    font-weight: 600;
    background: #cbd5f5;
    color: #1e293b;
}

.system-health-widget__badge--ok {
    background: rgba(34, 197, 94, 0.18);
    color: #166534;
}

.system-health-widget__badge--warning {
    background: rgba(250, 204, 21, 0.2);
    color: #92400e;
}

.system-health-widget__badge--critical {
    background: rgba(239, 68, 68, 0.18);
    color: #991b1b;
}

.system-health-widget__badge--muted {
    background: rgba(148, 163, 184, 0.25);
    color: #475569;
}

.system-health-widget__error {
    font-size: 12px;
    color: #dc2626;
    background: rgba(254, 226, 226, 0.6);
    border-radius: 8px;
    padding: 8px 10px;
    width: 100%;
}

.admin-dashboard__cards {
    display: grid;
    gap: 16px;
}

.admin-dashboard__cards--two {
    grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
}

.admin-dashboard__card {
    background: #f8fafc;
    border-radius: 14px;
    padding: 18px;
    display: flex;
    flex-direction: column;
    gap: 16px;
}

.admin-dashboard__card--full {
    grid-column: 1 / -1;
}

.admin-dashboard__card-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
}

.admin-dashboard__card-header h2,
.admin-dashboard__card-header h3 {
    margin: 0;
    font-size: 18px;
    font-weight: 600;
    color: #0f172a;
}

.admin-dashboard__card-body {
    display: flex;
    flex-direction: column;
    gap: 12px;
}

.admin-dashboard__list {
    list-style: none;
    padding: 0;
    margin: 0;
    display: flex;
    flex-direction: column;
    gap: 12px;
}

.admin-dashboard__list-item {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    padding: 12px;
    background: #ffffff;
    border-radius: 12px;
    box-shadow: inset 0 0 0 1px rgba(148, 163, 184, 0.25);
}

.admin-dashboard__list-title {
    font-weight: 600;
    color: #0f172a;
}

.admin-dashboard__list-subtitle {
    font-size: 13px;
    color: #64748b;
}

.admin-dashboard__table {
    width: 100%;
    border-collapse: collapse;
    font-size: 14px;
}

.admin-dashboard__table th,
.admin-dashboard__table td {
    padding: 10px 12px;
    text-align: left;
    border-bottom: 1px solid #e2e8f0;
}

.admin-dashboard__table th {
    color: #64748b;
    font-weight: 500;
    font-size: 13px;
    text-transform: uppercase;
    letter-spacing: 0.04em;
}

.admin-dashboard__filters-inline {
    display: flex;
    flex-wrap: wrap;
    gap: 12px;
    align-items: center;
}

.admin-dashboard__search {
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 8px 12px;
    border-radius: 10px;
    border: 1px solid #e2e8f0;
    background: #ffffff;
}

.admin-dashboard__search input {
    border: none;
    outline: none;
    font-size: 14px;
    color: #0f172a;
    width: 200px;
}

.admin-dashboard__export {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    align-items: center;
}

.admin-dashboard__export h4 {
    margin: 0;
    font-size: 15px;
    font-weight: 600;
    color: #0f172a;
}

.admin-dashboard__export-buttons {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
}

.admin-dashboard__btn-export {
    border: 1px solid #cbd5f5;
    background: #fff;
    padding: 8px 12px;
    border-radius: 10px;
    cursor: pointer;
    font-size: 13px;
    color: #1e293b;
    transition: background 0.2s ease, color 0.2s ease;
}

.admin-dashboard__btn-export:hover,
.admin-dashboard__btn-export:focus {
    background: #e0ecff;
    color: #1d4ed8;
}

.admin-dashboard__auto-export {
    display: flex;
    gap: 8px;
    align-items: center;
    flex-wrap: wrap;
}

.admin-dashboard__tag {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 6px 10px;
    border-radius: 999px;
    background: rgba(148, 163, 184, 0.16);
    color: #475569;
    font-size: 12px;
    font-weight: 600;
}

.admin-dashboard__table tbody tr:hover {
    background: rgba(148, 163, 184, 0.08);
}

.admin-dashboard__table--compact th,
.admin-dashboard__table--compact td {
    padding: 8px 10px;
}

.admin-dashboard__table-footer {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-top: 12px;
    font-size: 13px;
    color: #64748b;
}

.admin-dashboard__muted {
    color: #94a3b8;
    font-size: 13px;
}

.admin-dashboard__empty {
    padding: 24px;
    text-align: center;
    color: #94a3b8;
    font-size: 14px;
    background: #ffffff;
    border-radius: 12px;
}

.admin-dashboard__inline-controls {
    display: flex;
    align-items: center;
    gap: 12px;
    flex-wrap: wrap;
}

.admin-dashboard__chart-actions {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 12px;
    margin-bottom: 12px;
}

.admin-dashboard__chart-wrapper {
    position: relative;
    min-height: 320px;
    padding: 8px;
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 12px;
}

.admin-dashboard__chart-wrapper canvas {
    width: 100%;
    height: 320px;
}

.admin-dashboard__chart-placeholder {
    position: absolute;
    inset: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    color: #94a3b8;
    font-size: 14px;
    background: rgba(255, 255, 255, 0.88);
    border-radius: 12px;
}

.admin-dashboard__toggle-group {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    flex-wrap: wrap;
}

.admin-dashboard__toggle {
    border: 1px solid #e2e8f0;
    background: #ffffff;
    color: #334155;
    padding: 8px 12px;
    border-radius: 10px;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.2s ease;
}

.admin-dashboard__toggle:hover,
.admin-dashboard__toggle:focus {
    border-color: #cbd5e1;
    box-shadow: 0 6px 18px rgba(148, 163, 184, 0.18);
}

.admin-dashboard__toggle--active {
    background: #1d4ed8;
    color: #ffffff;
    border-color: #1d4ed8;
    box-shadow: 0 8px 24px rgba(37, 99, 235, 0.25);
}

.admin-dashboard__select {
    border-radius: 8px;
    padding: 8px 12px;
    border: 1px solid #cbd5f5;
    background: #ffffff;
    font-size: 13px;
    color: #334155;
}

.admin-dashboard__badge {
    display: inline-flex;
    align-items: center;
    padding: 4px 10px;
    border-radius: 999px;
    font-size: 12px;
    font-weight: 600;
    background: rgba(148, 163, 184, 0.12);
    color: #475569;
}

.admin-dashboard__badge--green {
    background: rgba(16, 185, 129, 0.18);
    color: #047857;
}

.admin-dashboard__badge--blue {
    background: rgba(59, 130, 246, 0.18);
    color: #1d4ed8;
}

.admin-dashboard__badge--orange {
    background: rgba(249, 115, 22, 0.18);
    color: #c2410c;
}

.admin-dashboard__status {
    font-size: 13px;
    font-weight: 500;
    color: #475569;
}

/* Фильтры */
.admin-dashboard__filters {
    background: #f8fafc;
    border-radius: 12px;
    padding: 16px;
    border: 1px solid #e2e8f0;
}

.admin-dashboard__filters-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
}

.admin-dashboard__filters-header h3 {
    margin: 0;
    font-size: 16px;
    font-weight: 600;
    color: #0f172a;
}

.admin-dashboard__filters-toggle {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    border: none;
    background: #4f46e5;
    color: #ffffff;
    border-radius: 8px;
    padding: 8px 14px;
    font-size: 13px;
    cursor: pointer;
    transition: background 0.2s ease;
}

.admin-dashboard__filters-toggle:hover {
    background: #4338ca;
}

.admin-dashboard__filters-body {
    margin-top: 16px;
    display: flex;
    flex-direction: column;
    gap: 16px;
}

.admin-dashboard__filters-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 12px;
}

.admin-dashboard__filter-group {
    display: flex;
    flex-direction: column;
    gap: 6px;
}

.admin-dashboard__filter-group label {
    font-size: 13px;
    font-weight: 500;
    color: #475569;
}

.admin-dashboard__filter-input {
    border: 1px solid #cbd5e1;
    border-radius: 8px;
    padding: 8px 12px;
    font-size: 14px;
    color: #0f172a;
    background: #ffffff;
    transition: border-color 0.2s ease;
}

.admin-dashboard__filter-input:focus {
    outline: none;
    border-color: #4f46e5;
}

.admin-dashboard__filters-actions {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
}

.admin-dashboard__filters-preset {
    border: 1px solid #cbd5e1;
    background: #ffffff;
    border-radius: 8px;
    padding: 6px 12px;
    font-size: 13px;
    color: #475569;
    cursor: pointer;
    transition: all 0.2s ease;
}

.admin-dashboard__filters-preset:hover {
    background: #f1f5f9;
    border-color: #4f46e5;
    color: #4f46e5;
}

.admin-dashboard__filters-buttons {
    display: flex;
    gap: 12px;
}

.admin-dashboard__btn-secondary {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    border: 1px solid #cbd5e1;
    background: #ffffff;
    color: #475569;
    border-radius: 10px;
    padding: 10px 18px;
    font-size: 14px;
    cursor: pointer;
    transition: all 0.2s ease;
}

.admin-dashboard__btn-secondary:hover {
    background: #f1f5f9;
    border-color: #94a3b8;
}

/* Новые виджеты */
.admin-dashboard__alert-widget {
    background: linear-gradient(135deg, #fef3c7 0%, #fde68a 100%);
    border-left: 4px solid #f59e0b;
    border-radius: 12px;
    padding: 16px;
    display: flex;
    align-items: flex-start;
    gap: 12px;
}

.admin-dashboard__alert-widget--critical {
    background: linear-gradient(135deg, #fee2e2 0%, #fecaca 100%);
    border-left-color: #dc2626;
}

.admin-dashboard__alert-widget--warning {
    background: linear-gradient(135deg, #fef3c7 0%, #fde68a 100%);
    border-left-color: #f59e0b;
}

.admin-dashboard__alert-widget--ok {
    background: linear-gradient(135deg, #d1fae5 0%, #a7f3d0 100%);
    border-left-color: #10b981;
}

.admin-dashboard__alert-icon {
    font-size: 20px;
    flex-shrink: 0;
}

.admin-dashboard__alert-content {
    flex: 1;
}

.admin-dashboard__alert-title {
    font-weight: 600;
    font-size: 14px;
    color: #0f172a;
    margin-bottom: 4px;
}

.admin-dashboard__alert-message {
    font-size: 13px;
    color: #475569;
}

.admin-dashboard__progress-bar {
    height: 8px;
    background: rgba(148, 163, 184, 0.2);
    border-radius: 999px;
    overflow: hidden;
    margin-top: 8px;
}

.admin-dashboard__progress-fill {
    height: 100%;
    background: linear-gradient(90deg, #4f46e5, #6366f1);
    border-radius: 999px;
    transition: width 0.3s ease;
}

/* Ключевые метрики - большие карточки */
.admin-dashboard__key-metrics {
    display: grid;
    gap: 20px;
    grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
}

.admin-dashboard__key-metric {
    background: linear-gradient(135deg, #ffffff 0%, #f8fafc 100%);
    border-radius: 16px;
    padding: 24px;
    display: flex;
    flex-direction: column;
    gap: 16px;
    box-shadow: 0 4px 12px rgba(15, 23, 42, 0.08);
    border: 1px solid #e2e8f0;
    transition: transform 0.2s ease, box-shadow 0.2s ease;
}

.admin-dashboard__key-metric:hover {
    transform: translateY(-2px);
    box-shadow: 0 8px 24px rgba(15, 23, 42, 0.12);
}

.admin-dashboard__key-metric-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 12px;
}

.admin-dashboard__key-metric-title {
    font-size: 14px;
    font-weight: 600;
    color: #64748b;
    text-transform: uppercase;
    letter-spacing: 0.05em;
}

.admin-dashboard__key-metric-value {
    font-size: 36px;
    font-weight: 700;
    color: #0f172a;
    line-height: 1.2;
}

.admin-dashboard__key-metric-change {
    font-size: 14px;
    display: inline-flex;
    align-items: center;
    gap: 6px;
    font-weight: 600;
}

.admin-dashboard__key-metric-change--positive {
    color: #16a34a;
}

.admin-dashboard__key-metric-change--negative {
    color: #dc2626;
}

.admin-dashboard__key-metric-chart {
    height: 80px;
    margin-top: 8px;
    position: relative;
}

/* Дополнительные метрики - компактная сетка */
.admin-dashboard__secondary-metrics {
    display: grid;
    gap: 12px;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
}

.admin-dashboard__secondary-metric {
    background: #f8fafc;
    border-radius: 12px;
    padding: 14px;
    display: flex;
    flex-direction: column;
    gap: 4px;
}

.admin-dashboard__secondary-metric-label {
    font-size: 12px;
    color: #64748b;
    font-weight: 500;
}

.admin-dashboard__secondary-metric-value {
    font-size: 20px;
    font-weight: 600;
    color: #0f172a;
}

.admin-dashboard__secondary-metric-change {
    font-size: 11px;
    color: #64748b;
}

.admin-dashboard__card-body canvas {
    max-height: 300px;
}

@media (max-width: 768px) {
    .admin-dashboard {
        padding: 18px;
        border-radius: 12px;
    }

    .admin-dashboard__metrics-grid {
        grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
    }

    .admin-dashboard__key-metrics {
        grid-template-columns: 1fr;
    }

    .admin-dashboard__secondary-metrics {
        grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
    }

    .admin-dashboard__filters-grid {
        grid-template-columns: 1fr;
    }

    .admin-dashboard__filters-buttons {
        flex-direction: column;
    }

    .admin-dashboard__filters-buttons button {
        width: 100%;
    }
}
</style>
<div class="admin-dashboard" data-admin-dashboard>
    <div class="admin-dashboard__header">
        <div class="admin-dashboard__title">
            <h1>Административный дашборд</h1>
            <p>Отслеживайте показатели, заказы и тренды в едином окне</p>
        </div>
        <div class="admin-dashboard__actions">
            <button type="button" class="admin-dashboard__refresh" data-action="refresh-dashboard">
                <i class="fas fa-rotate-right"></i>
                Обновить данные
            </button>
        </div>
    </div>

    <section class="admin-dashboard__filters" data-role="filters">
        <div class="admin-dashboard__filters-header">
            <h3>Фильтры</h3>
            <button type="button" class="admin-dashboard__filters-toggle" data-action="toggle-filters">
                <i class="fas fa-filter"></i>
                <span>Показать фильтры</span>
            </button>
        </div>
        <div class="admin-dashboard__filters-body" data-role="filters-body" style="display: none;">
            <div class="admin-dashboard__filters-grid">
                <div class="admin-dashboard__filter-group">
                    <label for="filterDateFrom">Дата от</label>
                    <input type="date" id="filterDateFrom" class="admin-dashboard__filter-input" data-filter="date_from">
                </div>
                <div class="admin-dashboard__filter-group">
                    <label for="filterDateTo">Дата до</label>
                    <input type="date" id="filterDateTo" class="admin-dashboard__filter-input" data-filter="date_to">
                </div>
                <div class="admin-dashboard__filter-group">
                    <label for="filterCity">Город</label>
                    <input type="text" id="filterCity" class="admin-dashboard__filter-input" placeholder="Все города" data-filter="city">
                </div>
                <div class="admin-dashboard__filter-group">
                    <label for="filterWarehouse">Склад</label>
                    <input type="text" id="filterWarehouse" class="admin-dashboard__filter-input" placeholder="Все склады" data-filter="warehouses">
                </div>
                <div class="admin-dashboard__filter-group">
                    <label for="filterPaymentType">Тип оплаты</label>
                    <select id="filterPaymentType" class="admin-dashboard__filter-input" data-filter="payment_type">
                        <option value="">Все типы</option>
                        <option value="cash">Наличные</option>
                        <option value="sbp">СБП</option>
                        <option value="card">Карта</option>
                        <option value="invoice">По счету</option>
                    </select>
                </div>
            </div>
            <div class="admin-dashboard__filters-actions">
                <button type="button" class="admin-dashboard__filters-preset" data-preset="today">Сегодня</button>
                <button type="button" class="admin-dashboard__filters-preset" data-preset="week">7 дней</button>
                <button type="button" class="admin-dashboard__filters-preset" data-preset="month">30 дней</button>
                <button type="button" class="admin-dashboard__filters-preset" data-preset="quarter">Квартал</button>
                <button type="button" class="admin-dashboard__filters-preset" data-preset="year">Год</button>
            </div>
            <div class="admin-dashboard__filters-buttons">
                <button type="button" class="admin-dashboard__refresh" data-action="apply-filters">
                    <i class="fas fa-check"></i>
                    Применить
                </button>
                <button type="button" class="admin-dashboard__btn-secondary" data-action="reset-filters">
                    <i class="fas fa-times"></i>
                    Сбросить
                </button>
            </div>
        </div>
    </section>

    <nav class="admin-dashboard__tabs" role="tablist">
        <button type="button" class="admin-dashboard__tab admin-dashboard__tab--active" data-dashboard-tab="overview">Дашборд</button>
        <button type="button" class="admin-dashboard__tab" data-dashboard-tab="orders">Заказы</button>
        <button type="button" class="admin-dashboard__tab" data-dashboard-tab="requests">Заявки</button>
        <button type="button" class="admin-dashboard__tab" data-dashboard-tab="clients">Клиенты</button>
        <button type="button" class="admin-dashboard__tab" data-dashboard-tab="reports">Отчёты</button>
        <button type="button" class="admin-dashboard__tab" data-dashboard-tab="analytics">Аналитика</button>
    </nav>

    <div class="admin-dashboard__panels">
        <section class="admin-dashboard__panel admin-dashboard__panel--active" data-dashboard-panel="overview">
            <!-- Ключевые метрики (4 большие карточки) -->
            <div class="admin-dashboard__key-metrics">
                <div class="admin-dashboard__key-metric" data-key-metric="revenue">
                    <div class="admin-dashboard__key-metric-header">
                        <div>
                            <div class="admin-dashboard__key-metric-title">Выручка</div>
                            <div class="admin-dashboard__key-metric-value" data-field="key-metric-revenue">—</div>
                            <div class="admin-dashboard__key-metric-change" data-field="key-metric-revenue-change">—</div>
                        </div>
                    </div>
                    <div class="admin-dashboard__key-metric-chart" data-role="revenue-sparkline"></div>
                </div>

                <div class="admin-dashboard__key-metric" data-key-metric="profit">
                    <div class="admin-dashboard__key-metric-header">
                        <div>
                            <div class="admin-dashboard__key-metric-title">Прибыль</div>
                            <div class="admin-dashboard__key-metric-value" data-field="key-metric-profit">—</div>
                            <div class="admin-dashboard__key-metric-change" data-field="key-metric-profit-change">—</div>
                        </div>
                    </div>
                    <div class="admin-dashboard__key-metric-chart" data-role="profit-sparkline"></div>
                </div>

                <div class="admin-dashboard__key-metric" data-key-metric="orders">
                    <div class="admin-dashboard__key-metric-header">
                        <div>
                            <div class="admin-dashboard__key-metric-title">Заказы</div>
                            <div class="admin-dashboard__key-metric-value" data-field="key-metric-orders">—</div>
                            <div class="admin-dashboard__key-metric-change" data-field="key-metric-orders-change">—</div>
                        </div>
                    </div>
                    <div class="admin-dashboard__key-metric-chart" data-role="orders-status"></div>
                </div>

                <div class="admin-dashboard__key-metric" data-key-metric="clients">
                    <div class="admin-dashboard__key-metric-header">
                        <div>
                            <div class="admin-dashboard__key-metric-title">Клиенты</div>
                            <div class="admin-dashboard__key-metric-value" data-field="key-metric-clients">—</div>
                            <div class="admin-dashboard__key-metric-change" data-field="key-metric-clients-change">—</div>
                        </div>
                    </div>
                    <div class="admin-dashboard__key-metric-chart" data-role="clients-growth"></div>
                </div>
            </div>

            <!-- Дополнительные метрики (компактная сетка) -->
            <div class="admin-dashboard__secondary-metrics">
                <div class="admin-dashboard__secondary-metric">
                    <div class="admin-dashboard__secondary-metric-label">Средний чек</div>
                    <div class="admin-dashboard__secondary-metric-value" data-field="secondary-avg-order">—</div>
                    <div class="admin-dashboard__secondary-metric-change" data-field="secondary-avg-order-change">—</div>
                </div>
                <div class="admin-dashboard__secondary-metric">
                    <div class="admin-dashboard__secondary-metric-label">Конверсия</div>
                    <div class="admin-dashboard__secondary-metric-value" data-field="secondary-conversion">—</div>
                    <div class="admin-dashboard__secondary-metric-change" data-field="secondary-conversion-change">—</div>
                </div>
                <div class="admin-dashboard__secondary-metric">
                    <div class="admin-dashboard__secondary-metric-label">Возвраты</div>
                    <div class="admin-dashboard__secondary-metric-value" data-field="secondary-returns">—</div>
                    <div class="admin-dashboard__secondary-metric-change" data-field="secondary-returns-change">—</div>
                </div>
                <div class="admin-dashboard__secondary-metric">
                    <div class="admin-dashboard__secondary-metric-label">Активные юзеры</div>
                    <div class="admin-dashboard__secondary-metric-value" data-field="secondary-active-users">—</div>
                    <div class="admin-dashboard__secondary-metric-change" data-field="secondary-active-users-change">—</div>
                </div>
            </div>

            <section class="admin-dashboard__card admin-dashboard__card--full" data-card="problem-orders">
                <div class="admin-dashboard__card-header">
                    <h3>Требуют внимания</h3>
                    <button type="button" class="admin-dashboard__refresh" data-action="refresh-problems" style="padding:8px 14px;font-size:13px;">
                        <i class="fas fa-sync"></i>
                        Обновить
                    </button>
                </div>
                <div class="admin-dashboard__card-body" data-role="problem-orders">
                    <div class="admin-dashboard__muted">Загрузка...</div>
                </div>
            </section>

            <!-- Топ клиенты и Динамика выручки -->
            <div class="admin-dashboard__cards admin-dashboard__cards--two">
                <section class="admin-dashboard__card" data-card="top-clients">
                    <div class="admin-dashboard__card-header">
                        <h3>Топ клиенты</h3>
                    </div>
                    <div class="admin-dashboard__card-body">
                        <ul class="admin-dashboard__list" data-role="top-clients">
                            <li class="admin-dashboard__muted">Данные загружаются…</li>
                        </ul>
                    </div>
                </section>

                <section class="admin-dashboard__card" data-card="revenue-insights">
                    <div class="admin-dashboard__card-header">
                        <h3>Динамика выручки</h3>
                    </div>
                    <div class="admin-dashboard__card-body" data-role="revenue-overview">
                        <div class="admin-dashboard__muted">Загрузка динамики…</div>
                    </div>
                </section>
            </div>

            <!-- Посещаемость и видимость -->
            <div class="admin-dashboard__cards admin-dashboard__cards--two">
                <section class="admin-dashboard__card" data-card="online-stats">
                    <div class="admin-dashboard__card-header">
                        <h3>Сейчас онлайн</h3>
                        <button type="button" class="admin-dashboard__refresh" data-action="refresh-online" style="padding:8px 14px;font-size:13px;">
                            <i class="fas fa-sync"></i>
                            Обновить
                        </button>
                    </div>
                    <div class="admin-dashboard__card-body" data-role="online-stats">
                        <div class="admin-dashboard__muted">Загрузка...</div>
                    </div>
                </section>

                <section class="admin-dashboard__card" data-card="visits-chart">
                    <div class="admin-dashboard__card-header">
                        <h3>Посещаемость и видимость за 24 часа</h3>
                    </div>
                    <div class="admin-dashboard__card-body" data-role="visits-chart">
                        <div class="admin-dashboard__muted">Загрузка...</div>
                    </div>
                </section>
            </div>

            <!-- Состояние системы -->
            <section class="admin-dashboard__card admin-dashboard__card--full" data-card="system-health">
                <div class="admin-dashboard__card-header">
                    <h3>Состояние системы</h3>
                    <div class="admin-dashboard__inline-controls">
                        <span class="admin-dashboard__muted" data-field="system-health-status">—</span>
                        <button type="button" class="admin-dashboard__refresh" data-action="refresh-system-health" style="padding:8px 14px;font-size:13px;">
                            <i class="fas fa-heartbeat"></i>
                            Обновить
                        </button>
                    </div>
                </div>
                <div class="admin-dashboard__card-body">
                    <div class="system-health-widgets" data-role="system-health-widgets">
                        <div class="admin-dashboard__muted">Подготовка виджетов…</div>
                    </div>
                </div>
            </section>

            <!-- Мета-информация (скрыта внизу) -->
            <div class="admin-dashboard__summary-meta" style="margin-top: 8px; padding-top: 16px; border-top: 1px solid #e2e8f0;">
                <span data-field="summary-period">Период: —</span>
                <span data-field="summary-previous">Предыдущий период: —</span>
                <span data-field="summary-updated">Последнее обновление: —</span>
            </div>
        </section>

        <section class="admin-dashboard__panel" data-dashboard-panel="orders">
            <section class="admin-dashboard__card" data-card="status-funnel">
                <div class="admin-dashboard__card-header">
                    <h3>Воронка статусов</h3>
                </div>
                <div class="admin-dashboard__card-body">
                    <table class="admin-dashboard__table admin-dashboard__table--compact">
                        <thead>
                            <tr>
                                <th>Статус</th>
                                <th>Заказы</th>
                                <th>Доля</th>
                            </tr>
                        </thead>
                        <tbody data-role="status-funnel">
                            <tr>
                                <td colspan="3" class="admin-dashboard__empty">Загрузка...</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <section class="admin-dashboard__card admin-dashboard__card--full" data-card="recent-orders">
                <div class="admin-dashboard__card-header">
                    <h3>Последние заказы</h3>
                    <button type="button" class="admin-dashboard__refresh" data-action="reload-recent" style="padding:8px 14px;font-size:13px;">
                        <i class="fas fa-sync"></i>
                        Обновить
                    </button>
                </div>
                <div class="admin-dashboard__card-body" data-role="recent-orders">
                    <div class="admin-dashboard__empty">Данные загружаются…</div>
                </div>
            </section>

            <section class="admin-dashboard__card admin-dashboard__card--full">
                <div class="admin-dashboard__card-header">
                    <h3>Все заказы</h3>
                    <button type="button" class="admin-dashboard__refresh" data-action="reload-orders" style="padding:8px 14px;font-size:13px;">
                        <i class="fas fa-rotate"></i>
                        Обновить
                    </button>
                </div>
                <div class="admin-dashboard__card-body">
                    <div class="admin-dashboard__table-wrapper">
                        <table class="admin-dashboard__table" data-role="orders-table">
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Клиент</th>
                                    <th>Сумма</th>
                                    <th>Город/Склад</th>
                                    <th>Статус</th>
                                    <th>Дата заказа</th>
                                </tr>
                            </thead>
                            <tbody data-role="orders-body">
                                <tr>
                                    <td colspan="6" class="admin-dashboard__empty">Данные загружаются…</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div class="admin-dashboard__table-footer">
                        <span data-role="orders-total">Показано 0 заказов</span>
                    </div>
                </div>
            </section>
        </section>

        <section class="admin-dashboard__panel" data-dashboard-panel="analytics">
            <div class="admin-dashboard__cards admin-dashboard__cards--two">
                <section class="admin-dashboard__card" data-card="top-warehouses">
                    <div class="admin-dashboard__card-header">
                        <h3>Топ склады</h3>
                    </div>
                    <div class="admin-dashboard__card-body">
                        <table class="admin-dashboard__table admin-dashboard__table--compact">
                            <thead>
                                <tr>
                                    <th>Склад</th>
                                    <th>Город</th>
                                    <th>Заказы</th>
                                    <th>Выручка</th>
                                    <th>Доля</th>
                                </tr>
                            </thead>
                            <tbody data-role="top-warehouses">
                                <tr>
                                    <td colspan="5" class="admin-dashboard__empty">Загрузка...</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>

                <section class="admin-dashboard__card" data-card="payment-stats">
                    <div class="admin-dashboard__card-header">
                        <h3>Статистика по оплатам</h3>
                    </div>
                    <div class="admin-dashboard__card-body" data-role="payment-stats">
                        <div class="admin-dashboard__muted">Загрузка...</div>
                    </div>
                </section>
            </div>

            <div class="admin-dashboard__cards admin-dashboard__cards--two">
                <section class="admin-dashboard__card" data-card="client-segments">
                    <div class="admin-dashboard__card-header">
                        <h3>Сегменты клиентов</h3>
                    </div>
                    <div class="admin-dashboard__card-body" data-role="client-segments">
                        <div class="admin-dashboard__muted">Загрузка...</div>
                    </div>
                </section>

                <section class="admin-dashboard__card" data-card="cities">
                    <div class="admin-dashboard__card-header">
                        <h3>Топ города</h3>
                        <span class="admin-dashboard__badge admin-dashboard__badge--blue" data-field="cities-metric">По отправлениям</span>
                    </div>
                    <div class="admin-dashboard__card-body">
                        <table class="admin-dashboard__table admin-dashboard__table--compact">
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>Город</th>
                                    <th>Отправления</th>
                                    <th>Выручка</th>
                                    <th>Доля</th>
                                </tr>
                            </thead>
                            <tbody data-role="cities-body">
                                <tr>
                                    <td colspan="5" class="admin-dashboard__empty">Данные загружаются…</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>

                <section class="admin-dashboard__card" data-card="payments">
                    <div class="admin-dashboard__card-header">
                        <h3>Типы оплат</h3>
                    </div>
                    <div class="admin-dashboard__card-body">
                        <ul class="admin-dashboard__list" data-role="payment-types">
                            <li class="admin-dashboard__muted">Данные загружаются…</li>
                        </ul>
                    </div>
                </section>
            </div>

            <section class="admin-dashboard__card admin-dashboard__card--full" data-card="trends">
                <div class="admin-dashboard__card-header">
                    <h3>Тренды заказов и выручки</h3>
                    <div class="admin-dashboard__inline-controls">
                        <label for="adminTrendsPeriod" class="admin-dashboard__muted">Период</label>
                        <select id="adminTrendsPeriod" class="admin-dashboard__select" data-action="change-trends-period">
                            <option value="week">Неделя</option>
                            <option value="month" selected>Месяц</option>
                            <option value="quarter">Квартал</option>
                            <option value="year">Год</option>
                        </select>
                    </div>
                </div>
                <div class="admin-dashboard__card-body">
                    <div class="admin-dashboard__chart-actions">
                        <div class="admin-dashboard__inline-controls">
                            <span class="admin-dashboard__muted">Метрики</span>
                            <div class="admin-dashboard__toggle-group" data-role="trends-metrics">
                                <button type="button" class="admin-dashboard__toggle admin-dashboard__toggle--active" data-trend-metric="orders">Заказы</button>
                                <button type="button" class="admin-dashboard__toggle admin-dashboard__toggle--active" data-trend-metric="revenue">Выручка</button>
                            </div>
                        </div>
                    </div>
                    <div class="admin-dashboard__chart-wrapper" data-role="trends-chart-wrapper">
                        <canvas id="adminTrendsChart" data-role="trends-chart"></canvas>
                        <div class="admin-dashboard__chart-placeholder" data-role="trends-placeholder">Данные загружаются…</div>
                    </div>
                </div>
            </section>
        </section>

        <section class="admin-dashboard__panel" data-dashboard-panel="requests">
            <section class="admin-dashboard__card admin-dashboard__card--full">
                <div class="admin-dashboard__card-header">
                    <h3>Заявки на забор и доставку</h3>
                    <div class="admin-dashboard__filters-inline">
                        <div class="admin-dashboard__inline-controls">
                            <label class="admin-dashboard__muted" for="requestsStatusFilter">Статус</label>
                            <select id="requestsStatusFilter" class="admin-dashboard__select" data-request-filter="status">
                                <option value="">Все</option>
                                <option value="new">Новые</option>
                                <option value="accepted">Принятые</option>
                                <option value="in_transit">В пути</option>
                                <option value="picked_up">Забраны</option>
                                <option value="delivered">Доставлены</option>
                            </select>
                        </div>
                        <div class="admin-dashboard__inline-controls">
                            <label class="admin-dashboard__muted" for="requestsTypeFilter">Тип</label>
                            <select id="requestsTypeFilter" class="admin-dashboard__select" data-request-filter="type">
                                <option value="">Все типы</option>
                                <option value="pickup">Забор</option>
                                <option value="delivery">Доставка</option>
                                <option value="return">Возврат</option>
                            </select>
                        </div>
                        <div class="admin-dashboard__inline-controls">
                            <label class="admin-dashboard__muted" for="requestsDateFrom">Дата от</label>
                            <input id="requestsDateFrom" type="date" class="admin-dashboard__filter-input" data-request-filter="date_from">
                        </div>
                        <div class="admin-dashboard__inline-controls">
                            <label class="admin-dashboard__muted" for="requestsDateTo">Дата до</label>
                            <input id="requestsDateTo" type="date" class="admin-dashboard__filter-input" data-request-filter="date_to">
                        </div>
                        <div class="admin-dashboard__inline-controls">
                            <label class="admin-dashboard__muted" for="requestsSort">Сортировка</label>
                            <select id="requestsSort" class="admin-dashboard__select" data-request-filter="sort">
                                <option value="requested_at">По дате заявки</option>
                                <option value="status">По статусу</option>
                                <option value="client">По клиенту</option>
                                <option value="order_id">По заказу</option>
                            </select>
                        </div>
                        <div class="admin-dashboard__search">
                            <i class="fas fa-search"></i>
                            <input type="search" placeholder="Поиск по ID или клиенту" data-request-filter="search">
                        </div>
                        <button type="button" class="admin-dashboard__refresh" data-action="refresh-requests" style="padding:8px 14px;font-size:13px;">
                            <i class="fas fa-sync"></i>
                            Обновить
                        </button>
                    </div>
                </div>
                <div class="admin-dashboard__card-body">
                    <div class="admin-dashboard__table-wrapper">
                        <table class="admin-dashboard__table admin-dashboard__table--compact">
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Клиент</th>
                                    <th>Статус</th>
                                    <th>Тип</th>
                                    <th>Адрес</th>
                                    <th>Дата</th>
                                </tr>
                            </thead>
                            <tbody data-role="requests-body">
                                <tr>
                                    <td colspan="6" class="admin-dashboard__empty">Данные загружаются…</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div class="admin-dashboard__table-footer">
                        <span data-role="requests-total">Показано 0 заявок</span>
                        <span class="admin-dashboard__muted" data-role="requests-dates">Диапазон: —</span>
                    </div>
                    <div class="admin-dashboard__export">
                        <h4>Экспорт заявок</h4>
                        <div class="admin-dashboard__export-buttons">
                            <button type="button" class="admin-dashboard__btn-export" data-action="export-requests" data-format="csv">CSV</button>
                            <button type="button" class="admin-dashboard__btn-export" data-action="export-requests" data-format="xlsx">XLSX</button>
                            <button type="button" class="admin-dashboard__btn-export" data-action="export-requests" data-format="pdf">PDF</button>
                        </div>
                        <div class="admin-dashboard__auto-export">
                            <span class="admin-dashboard__tag"><i class="fas fa-clock"></i> Автоотправка</span>
                            <button type="button" class="admin-dashboard__btn-secondary" data-action="requests-autosend">Настроить</button>
                        </div>
                    </div>
                </div>
            </section>
        </section>

        <section class="admin-dashboard__panel" data-dashboard-panel="clients">
            <section class="admin-dashboard__card admin-dashboard__card--full">
                <div class="admin-dashboard__card-header">
                    <h3>Клиенты</h3>
                    <div class="admin-dashboard__filters-inline">
                        <div class="admin-dashboard__inline-controls">
                            <label class="admin-dashboard__muted" for="clientsStatusFilter">Статус</label>
                            <select id="clientsStatusFilter" class="admin-dashboard__select" data-client-filter="status">
                                <option value="">Все</option>
                                <option value="new">Новые</option>
                                <option value="active">Активные</option>
                                <option value="returning">Возвращающиеся</option>
                            </select>
                        </div>
                        <div class="admin-dashboard__inline-controls">
                            <label class="admin-dashboard__muted" for="clientsTypeFilter">Тип</label>
                            <select id="clientsTypeFilter" class="admin-dashboard__select" data-client-filter="type">
                                <option value="">Все типы</option>
                                <option value="b2b">B2B</option>
                                <option value="b2c">B2C</option>
                            </select>
                        </div>
                        <div class="admin-dashboard__inline-controls">
                            <label class="admin-dashboard__muted" for="clientsDateFrom">Дата регистрации от</label>
                            <input id="clientsDateFrom" type="date" class="admin-dashboard__filter-input" data-client-filter="date_from">
                        </div>
                        <div class="admin-dashboard__inline-controls">
                            <label class="admin-dashboard__muted" for="clientsDateTo">Дата регистрации до</label>
                            <input id="clientsDateTo" type="date" class="admin-dashboard__filter-input" data-client-filter="date_to">
                        </div>
                        <div class="admin-dashboard__inline-controls">
                            <label class="admin-dashboard__muted" for="clientsSort">Сортировка</label>
                            <select id="clientsSort" class="admin-dashboard__select" data-client-filter="sort">
                                <option value="id">По ID</option>
                                <option value="name">По имени</option>
                                <option value="email">По email</option>
                            </select>
                        </div>
                        <div class="admin-dashboard__search">
                            <i class="fas fa-search"></i>
                            <input type="search" placeholder="Поиск по клиенту или телефону" data-client-filter="search">
                        </div>
                        <button type="button" class="admin-dashboard__refresh" data-action="refresh-clients" style="padding:8px 14px;font-size:13px;">
                            <i class="fas fa-sync"></i>
                            Обновить
                        </button>
                    </div>
                </div>
                <div class="admin-dashboard__card-body">
                    <div class="admin-dashboard__table-wrapper">
                        <table class="admin-dashboard__table admin-dashboard__table--compact">
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Имя</th>
                                    <th>Контакты</th>
                                    <th>Тип</th>
                                    <th>Статус</th>
                                    <th>Регистрация</th>
                                </tr>
                            </thead>
                            <tbody data-role="clients-body">
                                <tr>
                                    <td colspan="6" class="admin-dashboard__empty">Данные загружаются…</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div class="admin-dashboard__table-footer">
                        <span data-role="clients-total">Показано 0 клиентов</span>
                        <span class="admin-dashboard__muted" data-role="clients-dates">Диапазон: —</span>
                    </div>
                    <div class="admin-dashboard__export">
                        <h4>Экспорт клиентов</h4>
                        <div class="admin-dashboard__export-buttons">
                            <button type="button" class="admin-dashboard__btn-export" data-action="export-clients" data-format="csv">CSV</button>
                            <button type="button" class="admin-dashboard__btn-export" data-action="export-clients" data-format="xlsx">XLSX</button>
                            <button type="button" class="admin-dashboard__btn-export" data-action="export-clients" data-format="pdf">PDF</button>
                        </div>
                        <div class="admin-dashboard__auto-export">
                            <span class="admin-dashboard__tag"><i class="fas fa-paper-plane"></i> Автосообщения</span>
                            <button type="button" class="admin-dashboard__btn-secondary" data-action="clients-autosend">Настроить</button>
                        </div>
                    </div>
                </div>
            </section>
        </section>

        <section class="admin-dashboard__panel" data-dashboard-panel="reports">
            <section class="admin-dashboard__card admin-dashboard__card--full">
                <div class="admin-dashboard__card-header">
                    <h3>Отчёты</h3>
                    <div class="admin-dashboard__filters-inline">
                        <div class="admin-dashboard__inline-controls">
                            <label class="admin-dashboard__muted" for="reportsType">Тип</label>
                            <select id="reportsType" class="admin-dashboard__select" data-report-filter="type">
                                <option value="">Все</option>
                                <option value="daily">Дневные</option>
                                <option value="weekly">Недельные</option>
                                <option value="monthly">Месячные</option>
                            </select>
                        </div>
                        <div class="admin-dashboard__inline-controls">
                            <label class="admin-dashboard__muted" for="reportsStatus">Статус</label>
                            <select id="reportsStatus" class="admin-dashboard__select" data-report-filter="status">
                                <option value="">Любой</option>
                                <option value="scheduled">Запланирован</option>
                                <option value="sent">Отправлен</option>
                                <option value="failed">Ошибка</option>
                            </select>
                        </div>
                        <div class="admin-dashboard__inline-controls">
                            <label class="admin-dashboard__muted" for="reportsDateFrom">Дата от</label>
                            <input id="reportsDateFrom" type="date" class="admin-dashboard__filter-input" data-report-filter="date_from">
                        </div>
                        <div class="admin-dashboard__inline-controls">
                            <label class="admin-dashboard__muted" for="reportsDateTo">Дата до</label>
                            <input id="reportsDateTo" type="date" class="admin-dashboard__filter-input" data-report-filter="date_to">
                        </div>
                        <div class="admin-dashboard__search">
                            <i class="fas fa-search"></i>
                            <input type="search" placeholder="Поиск по ID или получателю" data-report-filter="search">
                        </div>
                        <button type="button" class="admin-dashboard__refresh" data-action="refresh-reports" style="padding:8px 14px;font-size:13px;">
                            <i class="fas fa-sync"></i>
                            Обновить
                        </button>
                    </div>
                </div>
                <div class="admin-dashboard__card-body">
                    <div class="admin-dashboard__table-wrapper">
                        <table class="admin-dashboard__table admin-dashboard__table--compact">
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Тип</th>
                                    <th>Получатель</th>
                                    <th>Статус</th>
                                    <th>Период</th>
                                    <th>Обновлён</th>
                                </tr>
                            </thead>
                            <tbody data-role="reports-body">
                                <tr>
                                    <td colspan="6" class="admin-dashboard__empty">Данные загружаются…</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div class="admin-dashboard__table-footer">
                        <span data-role="reports-total">Показано 0 отчётов</span>
                        <span class="admin-dashboard__muted" data-role="reports-dates">Диапазон: —</span>
                    </div>
                    <div class="admin-dashboard__export">
                        <h4>Экспорт отчётов</h4>
                        <div class="admin-dashboard__export-buttons">
                            <button type="button" class="admin-dashboard__btn-export" data-action="export-reports" data-format="csv">CSV</button>
                            <button type="button" class="admin-dashboard__btn-export" data-action="export-reports" data-format="xlsx">XLSX</button>
                            <button type="button" class="admin-dashboard__btn-export" data-action="export-reports" data-format="pdf">PDF</button>
                        </div>
                        <div class="admin-dashboard__auto-export">
                            <span class="admin-dashboard__tag"><i class="fas fa-robot"></i> Автоотправка отчётов</span>
                            <button type="button" class="admin-dashboard__btn-secondary" data-action="reports-autosend">Включить</button>
                        </div>
                    </div>
                </div>
            </section>
        </section>
    </div>
</div>

<script src="/accountant/js/accountant-data.js"></script>
<script id="systemHealthWidgetsScript" src="/admin/js/system-health-widgets.js"></script>
<script src="/admin/js/dashboard-activity.js"></script>
<script src="/admin/js/dashboard.js"></script>
<script>
    const runInitializeAdminDashboard = () => {
        if (typeof window.initializeAdminDashboard === 'function') {
            window.initializeAdminDashboard();
        }
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', runInitializeAdminDashboard, { once: true });
    } else {
        runInitializeAdminDashboard();
    }
</script>
