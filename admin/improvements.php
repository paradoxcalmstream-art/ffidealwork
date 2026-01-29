<?php
require_once __DIR__ . '/../session_init.php';
require_once __DIR__ . '/../auth_helper.php';

session_start();

if (!isset($_SESSION['role'])) {
    http_response_code(403);
    echo 'Доступ запрещён';
    return;
}

requireRole(['admin', 'manager']);

header('Content-Type: text/html; charset=utf-8');
?>
<style>
.improvements-page {
    display: flex;
    flex-direction: column;
    gap: 20px;
}

.improvements-page__header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
    flex-wrap: wrap;
    padding-bottom: 16px;
    border-bottom: 1px solid #e2e8f0;
}

.improvements-page__title {
    margin: 0;
    font-size: 24px;
    font-weight: 600;
    color: #0f172a;
}

.improvements-page__actions {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
}

.improvements-btn {
    border: none;
    border-radius: 10px;
    background: #4f46e5;
    color: #ffffff;
    padding: 10px 16px;
    font-size: 14px;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    transition: background 0.2s ease, transform 0.1s ease;
    font-weight: 500;
}

.improvements-btn:hover {
    background: #4338ca;
    transform: translateY(-1px);
}

.improvements-btn:active {
    transform: translateY(0);
}

.improvements-btn--ghost {
    background: transparent;
    color: #64748b;
    border: 1px solid #e2e8f0;
}

.improvements-btn--ghost:hover {
    background: #f8fafc;
    color: #0f172a;
    border-color: #cbd5e1;
}

.improvements-btn--light {
    background: #f1f5f9;
    color: #0f172a;
}

.improvements-btn--light:hover {
    background: #e2e8f0;
}

.improvements-page__columns {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(320px, 1fr));
    gap: 20px;
}

.improvements-column {
    background: #ffffff;
    border-radius: 12px;
    border: 1px solid #e2e8f0;
    padding: 18px;
    display: flex;
    flex-direction: column;
    gap: 14px;
}

.improvements-column__header {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 12px;
    flex-wrap: wrap;
}

.improvements-column__title {
    margin: 4px 0 0;
    font-size: 17px;
    font-weight: 600;
    color: #0f172a;
}

.improvements-column__badge {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 28px;
    padding: 4px 10px;
    border-radius: 999px;
    background: #f1f5f9;
    color: #475569;
    font-weight: 600;
    font-size: 13px;
}

.improvements-column__stats {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(100px, 1fr));
    gap: 8px;
    font-size: 12px;
    color: #64748b;
    background: #f8fafc;
    border-radius: 8px;
    padding: 10px;
    border: 1px solid #f1f5f9;
}

.improvements-column__filters {
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.improvements-filter {
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 8px 12px;
    background: #ffffff;
    border-radius: 8px;
    border: 1px solid #e2e8f0;
    transition: border-color 0.2s ease;
}

.improvements-filter:focus-within {
    border-color: #4f46e5;
}

.improvements-filter input[type="text"] {
    width: 100%;
    border: none;
    background: transparent;
    outline: none;
    color: #0f172a;
    font-size: 14px;
}

.improvements-filter input[type="text"]::placeholder {
    color: #94a3b8;
}

.improvements-filter input[type="checkbox"] {
    accent-color: #4f46e5;
    width: 16px;
    height: 16px;
    cursor: pointer;
}

.improvements-filter__label {
    font-weight: 500;
    color: #475569;
    font-size: 13px;
    cursor: pointer;
    user-select: none;
}

.improvements-list {
    display: flex;
    flex-direction: column;
    gap: 12px;
}

.improvements-card {
    border: 1px solid #e2e8f0;
    border-radius: 10px;
    padding: 14px;
    display: flex;
    flex-direction: column;
    gap: 10px;
    background: #ffffff;
    transition: border-color 0.2s ease, box-shadow 0.2s ease;
    cursor: pointer;
}

.improvements-card:hover {
    border-color: #cbd5e1;
    box-shadow: 0 4px 12px rgba(15, 23, 42, 0.06);
}

.improvements-card__header {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 10px;
}

.improvements-card__title {
    margin: 0;
    font-size: 15px;
    font-weight: 600;
    color: #0f172a;
    line-height: 1.4;
}

.improvements-card__status {
    padding: 4px 10px;
    border-radius: 6px;
    font-size: 11px;
    background: #f1f5f9;
    color: #475569;
    font-weight: 600;
    white-space: nowrap;
    text-transform: uppercase;
    letter-spacing: 0.03em;
}

.improvements-card__meta {
    display: flex;
    flex-direction: column;
    gap: 4px;
    color: #64748b;
    font-size: 13px;
}

.improvements-card__actions {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
    margin-top: 4px;
}

.improvements-card__details {
    padding: 12px;
    background: #f8fafc;
    color: #475569;
    border-radius: 8px;
    font-size: 13px;
    border: 1px solid #f1f5f9;
    line-height: 1.5;
}

.improvements-card__details-title {
    font-weight: 600;
    margin-bottom: 6px;
    display: block;
    color: #0f172a;
}

.improvements-tag {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    padding: 4px 8px;
    border-radius: 6px;
    background: #f1f5f9;
    color: #475569;
    font-size: 12px;
    font-weight: 500;
}

.improvements-empty {
    padding: 24px;
    border: 1px dashed #e2e8f0;
    border-radius: 10px;
    color: #94a3b8;
    background: #f8fafc;
    text-align: center;
    font-size: 14px;
}

.improvements-modal {
    position: fixed;
    inset: 0;
    background: rgba(15, 23, 42, 0.5);
    backdrop-filter: blur(4px);
    display: none;
    align-items: center;
    justify-content: center;
    padding: 16px;
    z-index: 1000;
}

.improvements-modal__content {
    background: #ffffff;
    max-width: 600px;
    width: 100%;
    border-radius: 12px;
    padding: 24px;
    box-shadow: 0 20px 50px rgba(15, 23, 42, 0.2);
    display: flex;
    flex-direction: column;
    gap: 16px;
    max-height: 90vh;
    overflow-y: auto;
}

.improvements-modal__header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 16px;
    padding-bottom: 16px;
    border-bottom: 1px solid #e2e8f0;
}

.improvements-modal__title {
    margin: 0;
    font-size: 20px;
    font-weight: 600;
    color: #0f172a;
}

.improvements-modal__close {
    border: none;
    background: #f1f5f9;
    width: 32px;
    height: 32px;
    border-radius: 8px;
    font-size: 20px;
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
    color: #64748b;
    transition: background 0.2s ease;
}

.improvements-modal__close:hover {
    background: #e2e8f0;
    color: #0f172a;
}

.improvements-modal__meta {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 12px;
    font-size: 14px;
    color: #64748b;
}

.improvements-modal__description {
    padding: 14px;
    background: #f8fafc;
    border-radius: 8px;
    border: 1px solid #f1f5f9;
    line-height: 1.6;
    color: #475569;
}

.improvements-status-new { background: #dbeafe; color: #1e40af; }
.improvements-status-done { background: #d1fae5; color: #065f46; }

.improvements-modal__section {
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.improvements-modal__label {
    font-weight: 600;
    color: #0f172a;
    font-size: 14px;
}

.improvements-modal__value {
    color: #475569;
    word-break: break-word;
    font-size: 14px;
    line-height: 1.5;
}

.improvements-modal__row {
    display: flex;
    gap: 10px;
    align-items: flex-start;
    flex-wrap: wrap;
}

.improvements-highlight {
    outline: 2px solid #f59e0b;
    outline-offset: 2px;
    animation: highlight-pulse 2s ease-in-out;
}

@keyframes highlight-pulse {
    0%, 100% { outline-color: #f59e0b; }
    50% { outline-color: #fbbf24; }
}

@media (max-width: 768px) {
    .improvements-page__columns {
        grid-template-columns: 1fr;
    }

    .improvements-column {
        padding: 14px;
    }

    .improvements-column__filters {
        grid-template-columns: 1fr;
    }

    .improvements-modal__content {
        padding: 20px;
        max-height: 85vh;
    }

    .improvements-modal__meta {
        grid-template-columns: 1fr;
    }
}

@media (max-width: 480px) {
    .improvements-page__header {
        flex-direction: column;
        align-items: flex-start;
    }

    .improvements-page__title {
        font-size: 20px;
    }

    .improvements-card {
        padding: 12px;
    }

    .improvements-modal__content {
        padding: 16px;
    }
}
</style>

<div class="improvements-page" id="improvementsPage">
    <div class="improvements-page__header">
        <h1 class="improvements-page__title">Доработки</h1>
        <div class="improvements-page__actions">
            <button class="improvements-btn improvements-btn--ghost" type="button" id="improvementsShowAll">Все статусы</button>
            <button class="improvements-btn" type="button" id="improvementsRefresh">
                <span>Обновить</span>
            </button>
        </div>
    </div>
    <div class="improvements-page__columns" id="improvementsColumns" aria-live="polite">
        <section class="improvements-column" data-status="new">
            <div class="improvements-column__header">
                <div>
                    <p class="improvements-card__status improvements-status-new">Активные</p>
                    <h2 class="improvements-column__title">Новые заявки</h2>
                </div>
                <span class="improvements-column__badge" id="improvementsBadgeNew">0</span>
            </div>
            <div class="improvements-column__stats" id="improvementsStatsNew"></div>
            <div class="improvements-column__filters">
                <label class="improvements-filter" for="improvementsFilterQueryNew">
                    <span class="improvements-filter__label">Поиск</span>
                    <input type="text" id="improvementsFilterQueryNew" placeholder="Заголовок, контакт или URL" />
                </label>
                <label class="improvements-filter">
                    <input type="checkbox" id="improvementsFilterSelectorNew" />
                    <span class="improvements-filter__label">Только с селектором</span>
                </label>
                <label class="improvements-filter">
                    <input type="checkbox" id="improvementsFilterScreenshotNew" />
                    <span class="improvements-filter__label">Только со скрином</span>
                </label>
            </div>
            <div class="improvements-list" id="improvementsListNew"></div>
        </section>
        <section class="improvements-column" data-status="done">
            <div class="improvements-column__header">
                <div>
                    <p class="improvements-card__status improvements-status-done">Выполненные</p>
                    <h2 class="improvements-column__title">Готовые решения</h2>
                </div>
                <span class="improvements-column__badge" id="improvementsBadgeDone">0</span>
            </div>
            <div class="improvements-column__stats" id="improvementsStatsDone"></div>
            <div class="improvements-column__filters">
                <label class="improvements-filter" for="improvementsFilterQueryDone">
                    <span class="improvements-filter__label">Поиск</span>
                    <input type="text" id="improvementsFilterQueryDone" placeholder="Заголовок, контакт или URL" />
                </label>
                <label class="improvements-filter">
                    <input type="checkbox" id="improvementsFilterSelectorDone" />
                    <span class="improvements-filter__label">Только с селектором</span>
                </label>
                <label class="improvements-filter">
                    <input type="checkbox" id="improvementsFilterScreenshotDone" />
                    <span class="improvements-filter__label">Только со скрином</span>
                </label>
            </div>
            <div class="improvements-list" id="improvementsListDone"></div>
        </section>
    </div>
</div>

<div class="improvements-modal" id="improvementCardModal" role="dialog" aria-modal="true" aria-labelledby="improvementCardTitle">
    <div class="improvements-modal__content">
        <div class="improvements-modal__header">
            <h2 class="improvements-modal__title" id="improvementCardTitle">Карточка заявки</h2>
            <button class="improvements-modal__close" type="button" aria-label="Закрыть" id="improvementCardClose">×</button>
        </div>
        <div class="improvements-modal__meta" id="improvementCardMeta"></div>
        <div class="improvements-modal__section">
            <div class="improvements-modal__label">Детали</div>
            <div class="improvements-modal__description" id="improvementCardDescription"></div>
        </div>
        <div class="improvements-modal__section">
            <div class="improvements-modal__label">Селектор элемента</div>
            <div class="improvements-modal__row">
                <div class="improvements-modal__value" id="improvementCardSelector"></div>
                <button class="improvements-btn improvements-btn--ghost" type="button" id="improvementCardViewElement">Посмотреть элемент</button>
            </div>
        </div>
        <div class="improvements-modal__section">
            <div class="improvements-modal__label">Скриншот</div>
            <div class="improvements-modal__row">
                <div class="improvements-modal__value" id="improvementCardScreenshot"></div>
                <button class="improvements-btn improvements-btn--ghost" type="button" id="improvementCardViewScreenshot">Посмотреть скрин</button>
            </div>
        </div>
        <div class="improvements-card__actions">
            <button class="improvements-btn" type="button" id="improvementCardDone">Отметить выполненной</button>
            <button class="improvements-btn improvements-btn--ghost" type="button" id="improvementCardDelete">Удалить</button>
        </div>
    </div>
</div>

<script>
if (window.initializeImprovements) {
    window.initializeImprovements();
}
</script>
