<?php
// Страница "Наши тарифы" — статическая
?>
<!DOCTYPE html>
<html lang="ru" data-theme="auto">
<head>
    <meta charset="utf-8">
    <title>Наши тарифы — FF IDEAL TranSport</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light dark">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <link rel="stylesheet" href="styles/auth_form.css?v=<?php echo time(); ?>">
    <style>
        .tariffs-wrapper {
            max-width: 1100px !important;
            margin: 0 auto !important;
        }
        .tariffs-header {
            margin-bottom: 1.5rem !important;
        }
        .tariffs-header h1 {
            font-size: clamp(1.8rem, 3.2vw, 2.4rem) !important;
            font-weight: 700 !important;
            margin-bottom: 0.75rem !important;
            color: var(--auth-primary) !important;
            letter-spacing: -0.02em !important;
        }
        .tariffs-header p {
            font-size: 0.95rem !important;
            color: var(--auth-text-secondary) !important;
            max-width: 720px !important;
        }
        .tariff-badges {
            margin-top: 0.75rem !important;
            display: flex !important;
            flex-wrap: wrap !important;
            gap: 0.5rem !important;
        }
        .tariff-badge {
            padding: 0.25rem 0.7rem !important;
            border-radius: 999px !important;
            border: 1px solid var(--auth-border) !important;
            font-size: 0.8rem !important;
            color: var(--auth-text-secondary) !important;
            background: rgba(255,255,255,0.7) !important;
        }

        .tariffs-table-wrapper {
            margin-top: 1.5rem !important;
            overflow-x: auto !important;
        }
        .tariffs-table {
            width: 100% !important;
            border-collapse: collapse !important;
            font-size: 0.9rem !important;
        }
        .tariffs-table thead {
            background: rgba(0,0,0,0.02) !important;
        }
        .tariffs-table th,
        .tariffs-table td {
            padding: 0.6rem 0.75rem !important;
            border-bottom: 1px solid var(--auth-border-light, #e5e7eb) !important;
            text-align: left !important;
            vertical-align: top !important;
        }
        .tariffs-table th {
            font-weight: 600 !important;
            color: var(--auth-primary) !important;
            white-space: nowrap !important;
        }
        .tariff-dest-title {
            font-weight: 600 !important;
            margin-bottom: 0.1rem !important;
        }
        .tariff-region {
            font-size: 0.8rem !important;
            color: var(--auth-text-secondary) !important;
        }
        .tariffs-table td strong {
            font-weight: 600 !important;
            color: var(--auth-primary) !important;
        }
        .tariff-sub {
            font-size: 0.8rem !important;
            color: var(--auth-text-secondary) !important;
            margin-top: 0.1rem !important;
        }

        .tariffs-extra {
            margin-top: 1.75rem !important;
            font-size: 0.9rem !important;
            color: var(--auth-text-secondary) !important;
        }
        .tariffs-extra h2 {
            font-size: 1.05rem !important;
            font-weight: 600 !important;
            margin-bottom: 0.6rem !important;
            color: var(--auth-primary) !important;
        }
        .tariffs-extra ul {
            margin: 0 0 0.9rem 1.1rem !important;
            padding-left: 0 !important;
        }
        .tariffs-extra li + li {
            margin-top: 0.25rem !important;
        }

        @media (max-width: 768px) {
            .tariffs-header h1 {
                font-size: 1.6rem !important;
            }
            .tariffs-table th,
            .tariffs-table td {
                font-size: 0.85rem !important;
                white-space: nowrap !important;
            }
        }
    </style>
</head>

<body class="auth-page">

<header class="navbar" role="banner">
    <div class="nav-left">
        <a class="logo" href="auth_form.php" aria-label="На главную">FF IDEAL</a>
        <nav class="nav-links" aria-label="Основная навигация">
            <a href="auth_form.php#about">О компании</a>
            <a href="auth_form.php#location">Наши офисы</a>
            <a href="auth_form.php#contact">Контакты</a>
            <a href="auth_form.php#services">Услуги</a>
            <a href="tariffs.php">Тарифы</a>
        </nav>
    </div>

    <button class="burger" aria-label="Меню" aria-expanded="false" aria-controls="mobileMenu" onclick="toggleMenu(this)">
        <span></span><span></span><span></span>
    </button>

    <div id="mobileMenu" class="mobile-menu" hidden>
        <a href="auth_form.php#about" onclick="toggleMenuFromLink()">О компании</a>
        <a href="auth_form.php#location" onclick="toggleMenuFromLink()">Наши офисы</a>
        <a href="auth_form.php#contact" onclick="toggleMenuFromLink()">Контакты</a>
        <a href="auth_form.php#services" onclick="toggleMenuFromLink()">Услуги</a>
        <a href="oferta.php" onclick="toggleMenuFromLink()">Публичная оферта</a>
        <a href="tariffs.php" onclick="toggleMenuFromLink()">Тарифы</a>
    </div>
</header>

<main class="info-container" role="main">
    <section id="tariffs" class="info-section" aria-labelledby="tariffsTitle">
        <div class="glass tariffs-wrapper">

            <div class="tariffs-header">
                <h1 id="tariffsTitle">Наши тарифы на доставку до складов маркетплейсов</h1>
                <p>
                    Все цены указаны за одну стандартную коробку или одну паллету, без учёта дополнительных услуг.
                </p>
                <div class="tariff-badges">
                    <span class="tariff-badge">Работаем с Ozon, Wildberries, Яндекс Маркет</span>
                    <span class="tariff-badge">Стандартная коробка до 15 кг</span>
                    <span class="tariff-badge">Паллеты до 600 кг</span>
                </div>
            </div>

            <div class="tariffs-table-wrapper" aria-label="Таблица тарифов FF IDEAL">
                <table class="tariffs-table">
                    <thead>
                        <tr>
                            <th>Склад назначения</th>
                            <th>Стоимость за коробку</th>
                            <th>Стоимость за паллету</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td>
                                <div class="tariff-dest-title">Адыгейск</div>
                                <div class="tariff-region">Республика Адыгея</div>
                            </td>
                            <td>
                                <strong>350 ₽</strong>
                                <div class="tariff-sub">за стандартную коробку</div>
                            </td>
                            <td>
                                <strong>6 000 ₽</strong>
                                <div class="tariff-sub">за паллету</div>
                            </td>
                        </tr>
                        <tr>
                            <td>
                                <div class="tariff-dest-title">Адыгейск OZON</div>
                                <div class="tariff-region">Республика Адыгея</div>
                            </td>
                            <td><strong>350 ₽</strong><div class="tariff-sub">за стандартную коробку</div></td>
                            <td><strong>5 000 ₽</strong><div class="tariff-sub">за паллету</div></td>
                        </tr>
                        <tr>
                            <td>
                                <div class="tariff-dest-title">Владимир Воршинское</div>
                                <div class="tariff-region">Владимирская область</div>
                            </td>
                            <td><strong>500 ₽</strong><div class="tariff-sub">за стандартную коробку</div></td>
                            <td><strong>10 000 ₽</strong><div class="tariff-sub">за паллету</div></td>
                        </tr>
                        <tr>
                            <td>
                                <div class="tariff-dest-title">Волгоград</div>
                                <div class="tariff-region">Волгоградская область</div>
                            </td>
                            <td><strong>300 ₽</strong><div class="tariff-sub">за стандартную коробку</div></td>
                            <td><strong>5 000 ₽</strong><div class="tariff-sub">за паллету</div></td>
                        </tr>
                        <tr>
                            <td>
                                <div class="tariff-dest-title">Воронеж</div>
                                <div class="tariff-region">Воронежская область</div>
                            </td>
                            <td><strong>350 ₽</strong><div class="tariff-sub">за стандартную коробку</div></td>
                            <td><strong>7 000 ₽</strong><div class="tariff-sub">за паллету</div></td>
                        </tr>
                        <tr>
                            <td>
                                <div class="tariff-dest-title">Гривно OZON</div>
                                <div class="tariff-region">Московская область</div>
                            </td>
                            <td><strong>450 ₽</strong><div class="tariff-sub">за стандартную коробку</div></td>
                            <td><strong>8 000 ₽</strong><div class="tariff-sub">за паллету</div></td>
                        </tr>
                        <tr>
                            <td>
                                <div class="tariff-dest-title">Екатеринбург — Перспективный 12/2</div>
                                <div class="tariff-region">Свердловская область</div>
                            </td>
                            <td><strong>700 ₽</strong><div class="tariff-sub">за стандартную коробку</div></td>
                            <td><strong>14 000 ₽</strong><div class="tariff-sub">за паллету</div></td>
                        </tr>
                        <tr>
                            <td>
                                <div class="tariff-dest-title">Казань</div>
                                <div class="tariff-region">Республика Татарстан</div>
                            </td>
                            <td><strong>600 ₽</strong><div class="tariff-sub">за стандартную коробку</div></td>
                            <td><strong>10 500 ₽</strong><div class="tariff-sub">за паллету</div></td>
                        </tr>
                        <tr>
                            <td>
                                <div class="tariff-dest-title">Казань OZON</div>
                                <div class="tariff-region">Республика Татарстан</div>
                            </td>
                            <td><strong>600 ₽</strong><div class="tariff-sub">за стандартную коробку</div></td>
                            <td><strong>10 500 ₽</strong><div class="tariff-sub">за паллету</div></td>
                        </tr>
                        <tr>
                            <td>
                                <div class="tariff-dest-title">Коледино</div>
                                <div class="tariff-region">Московская область</div>
                            </td>
                            <td><strong>450 ₽</strong><div class="tariff-sub">за стандартную коробку</div></td>
                            <td><strong>8 000 ₽</strong><div class="tariff-sub">за паллету</div></td>
                        </tr>
                        <tr>
                            <td>
                                <div class="tariff-dest-title">Котовск</div>
                                <div class="tariff-region">Тамбовская область</div>
                            </td>
                            <td><strong>350 ₽</strong><div class="tariff-sub">за стандартную коробку</div></td>
                            <td><strong>7 000 ₽</strong><div class="tariff-sub">за паллету</div></td>
                        </tr>
                        <tr>
                            <td>
                                <div class="tariff-dest-title">Краснодар</div>
                                <div class="tariff-region">Краснодарский край</div>
                            </td>
                            <td><strong>350 ₽</strong><div class="tariff-sub">за стандартную коробку</div></td>
                            <td><strong>5 000 ₽</strong><div class="tariff-sub">за паллету</div></td>
                        </tr>
                        <tr>
                            <td>
                                <div class="tariff-dest-title">Невинномысск</div>
                                <div class="tariff-region">Ставропольский край</div>
                            </td>
                            <td><strong>250 ₽</strong><div class="tariff-sub">за стандартную коробку</div></td>
                            <td><strong>4 000 ₽</strong><div class="tariff-sub">за паллету</div></td>
                        </tr>
                        <tr>
                            <td>
                                <div class="tariff-dest-title">Новосемейкино</div>
                                <div class="tariff-region">Самарская область</div>
                            </td>
                            <td><strong>400 ₽</strong><div class="tariff-sub">за стандартную коробку</div></td>
                            <td><strong>10 500 ₽</strong><div class="tariff-sub">за паллету</div></td>
                        </tr>
                        <tr>
                            <td>
                                <div class="tariff-dest-title">Ногинск OZON</div>
                                <div class="tariff-region">Московская область</div>
                            </td>
                            <td><strong>450 ₽</strong><div class="tariff-sub">за стандартную коробку</div></td>
                            <td><strong>8 000 ₽</strong><div class="tariff-sub">за паллету</div></td>
                        </tr>
                        <tr>
                            <td>
                                <div class="tariff-dest-title">Обухово</div>
                                <div class="tariff-region">Московская область</div>
                            </td>
                            <td><strong>450 ₽</strong><div class="tariff-sub">за стандартную коробку</div></td>
                            <td><strong>8 000 ₽</strong><div class="tariff-sub">за паллету</div></td>
                        </tr>
                        <tr>
                            <td>
                                <div class="tariff-dest-title">Пенза</div>
                                <div class="tariff-region">Пензенская область</div>
                            </td>
                            <td><strong>450 ₽</strong><div class="tariff-sub">за стандартную коробку</div></td>
                            <td><strong>9 000 ₽</strong><div class="tariff-sub">за паллету</div></td>
                        </tr>
                        <tr>
                            <td>
                                <div class="tariff-dest-title">Подольск</div>
                                <div class="tariff-region">Московская область</div>
                            </td>
                            <td><strong>450 ₽</strong><div class="tariff-sub">за стандартную коробку</div></td>
                            <td><strong>8 000 ₽</strong><div class="tariff-sub">за паллету</div></td>
                        </tr>
                        <tr>
                            <td>
                                <div class="tariff-dest-title">Рязань</div>
                                <div class="tariff-region">Рязанская область</div>
                            </td>
                            <td><strong>450 ₽</strong><div class="tariff-sub">за стандартную коробку</div></td>
                            <td><strong>8 000 ₽</strong><div class="tariff-sub">за паллету</div></td>
                        </tr>
                        <tr>
                            <td>
                                <div class="tariff-dest-title">Самара OZON</div>
                                <div class="tariff-region">Самарская область</div>
                            </td>
                            <td><strong>600 ₽</strong><div class="tariff-sub">за стандартную коробку</div></td>
                            <td><strong>10 500 ₽</strong><div class="tariff-sub">за паллету</div></td>
                        </tr>
                        <tr>
                            <td>
                                <div class="tariff-dest-title">Сарапул</div>
                                <div class="tariff-region">Удмуртская Республика</div>
                            </td>
                            <td><strong>650 ₽</strong><div class="tariff-sub">за стандартную коробку</div></td>
                            <td><strong>12 000 ₽</strong><div class="tariff-sub">за паллету</div></td>
                        </tr>
                        <tr>
                            <td>
                                <div class="tariff-dest-title">Софьино OZON</div>
                                <div class="tariff-region">Московская область</div>
                            </td>
                            <td><strong>450 ₽</strong><div class="tariff-sub">за стандартную коробку</div></td>
                            <td><strong>8 000 ₽</strong><div class="tariff-sub">за паллету</div></td>
                        </tr>
                        <tr>
                            <td>
                                <div class="tariff-dest-title">СЦ Астрахань (Солянка)</div>
                                <div class="tariff-region">Астраханская область</div>
                            </td>
                            <td><strong>250 ₽</strong><div class="tariff-sub">за стандартную коробку</div></td>
                            <td><strong>0 ₽</strong><div class="tariff-sub">за паллету</div></td>
                        </tr>
                        <tr>
                            <td>
                                <div class="tariff-dest-title">Тула</div>
                                <div class="tariff-region">Тульская область</div>
                            </td>
                            <td><strong>450 ₽</strong><div class="tariff-sub">за стандартную коробку</div></td>
                            <td><strong>8 000 ₽</strong><div class="tariff-sub">за паллету</div></td>
                        </tr>
                        <tr>
                            <td>
                                <div class="tariff-dest-title">Электросталь</div>
                                <div class="tariff-region">Московская область</div>
                            </td>
                            <td><strong>550 ₽</strong><div class="tariff-sub">за стандартную коробку</div></td>
                            <td><strong>9 500 ₽</strong><div class="tariff-sub">за паллету</div></td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="tariffs-extra">
                <h2>Что входит в базовый тариф</h2>
                <ul>
                    <li>Доставка коробок и паллет до складов маркетплейсов (Ozon, Wildberries, Яндекс Маркет).</li>
                    <li>Работа с поставками по стандартным требованиям площадок.</li>
                    <li>Согласование графика отгрузки и оформление сопроводительных документов.</li>
                </ul>

                <h2>Дополнительная информация</h2>
                <ul>
                    <li>Стандартная коробка: ориентировочно до 60×40×40 см и до 15 кг.</li>
                    <li>Паллеты: до 220 см по высоте и до 600 кг по весу.</li>
                    <li>Цены указаны без учёта дополнительных услуг (маркировка, переупаковка, хранение и т.п.).</li>
                    <li>Нестандартные грузы и особые условия рассчитываются индивидуально после согласования с менеджером.</li>
                </ul>
            </div>

        </div>
    </section>
</main>

<footer class="site-footer">
    <div class="footer-content">
        <div class="footer-col">
            <h4>FF IDEAL</h4>
            <p>Логистика, приёмка, доставка и обработка грузов.</p>
        </div>

        <div class="footer-col">
            <h4>Документы</h4>
            <a href="/oferta.php">Публичная оферта</a>
            <a href="/privacy.php">Политика конфиденциальности</a>
        </div>

        <div class="footer-col">
            <h4>Контакты</h4>
            <p>+7 (922) 704-83-04</p>
            <p>info@ffideal.ru</p>
        </div>
    </div>

    <div class="footer-bottom">
        © 2025 FF IDEAL. Все права защищены.
    </div>
</footer>

<script>
function toggleMenu(btn){
    const menu = document.getElementById('mobileMenu');
    const expanded = btn.getAttribute('aria-expanded') === 'true';
    btn.setAttribute('aria-expanded', String(!expanded));
    if (menu) menu.hidden = expanded;
    btn.classList.toggle('open', !expanded);
    document.body.classList.toggle('menu-open', !expanded);
}
function closeMobileMenu(){
    const burger = document.querySelector('.burger');
    const menu = document.getElementById('mobileMenu');
    if (burger) {
        burger.classList.remove('open');
        burger.setAttribute('aria-expanded','false');
    }
    if (menu) {
        menu.hidden = true;
    }
    document.body.classList.remove('menu-open');
}
function toggleMenuFromLink(){
    closeMobileMenu();
}
</script>

</body>
</html>
