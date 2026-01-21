<?php
// Политика конфиденциальности — статическая страница
?>
<!DOCTYPE html>
<html lang="ru" data-theme="auto">
<head>
    <meta charset="utf-8">
    <title>Политика конфиденциальности — FF IDEAL TranSport</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light dark">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <link rel="stylesheet" href="styles/auth_form.css?v=<?php echo time(); ?>">
    <style>
        .privacy-wrapper {
            max-width: 900px !important;
            margin: 0 auto !important;
        }
        .privacy-text h1 {
            font-size: clamp(1.8rem, 3.2vw, 2.4rem) !important;
            font-weight: 700 !important;
            margin-bottom: 1rem !important;
            color: var(--auth-primary) !important;
            letter-spacing: -0.02em !important;
            text-align: center !important;
        }
        .privacy-meta {
            font-size: 0.9rem !important;
            color: var(--auth-text-secondary) !important;
            text-align: center !important;
            margin-bottom: 1.5rem !important;
        }
        .privacy-text h2 {
            font-size: 1.15rem !important;
            font-weight: 600 !important;
            margin: 1.5rem 0 0.75rem !important;
            color: var(--auth-primary) !important;
        }
        .privacy-text p,
        .privacy-text li {
            font-size: 0.95rem !important;
            line-height: 1.7 !important;
            color: var(--auth-text-secondary) !important;
        }
        .privacy-text p { margin-bottom: 0.5rem !important; }
        .privacy-text ol {
            margin: 0 0 0.75rem 1.25rem !important;
            padding-left: 0 !important;
        }
        .privacy-text li + li { margin-top: 0.35rem !important; }
        .privacy-footer-block {
            margin-top: 1.5rem !important;
            font-size: 0.95rem !important;
            color: var(--auth-text-secondary) !important;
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
        </nav>
    </div>

    <button class="burger" aria-label="Меню" aria-expanded="false" aria-controls="mobileMenu" onclick="toggleMenu(this)">
        <span></span><span></span><span></span>
    </button>

    <div id="mobileMenu" class="mobile-menu" hidden>
        <a href="auth_form.php#about" onclick="toggleMenuFromLink()">О компании</a>
        <a href="auth_form.php#location" onclick="toggleMenuFromLink()">Где мы</a>
        <a href="auth_form.php#contact" onclick="toggleMenuFromLink()">Контакты</a>
        <a href="auth_form.php#services" onclick="toggleMenuFromLink()">Услуги</a>
        <a href="oferta.php" onclick="toggleMenuFromLink()">Публичная оферта</a>
    </div>
</header>

<main class="info-container" role="main">
    <section id="privacy" class="info-section" aria-labelledby="privacyTitle">
        <div class="glass privacy-wrapper privacy-text">

            <h1 id="privacyTitle">ПОЛИТИКА КОНФИДЕНЦИАЛЬНОСТИ<br>и обработки персональных данных</h1>

            <p class="privacy-meta">
                Редакция от 27.11.2025 г. Настоящая Политика действует в отношении сайта
                <strong>https://ffideal.ru</strong> и услуг, предоставляемых ИП «Абдулханова Марьям Солтанахмедовна».
            </p>

            <p>
                Настоящая Политика конфиденциальности (далее — «Политика») определяет порядок обработки и защиты
                персональных данных пользователей сайта <strong>https://ffideal.ru</strong> (далее — «Сайт»),
                принадлежащего Индивидуальному предпринимателю
                <strong>Абдулхановой Марьям Солтанахмедовне</strong>, ОГРНИП 325050000089620, ИНН 050013077700
                (далее — «Оператор»).
            </p>

            <h2>1. Общие положения</h2>
            <ol>
                <li>1.1. Оператор осуществляет обработку персональных данных в соответствии с Федеральным законом
                    от 27.07.2006 №152‑ФЗ «О персональных данных» и иными нормативными актами РФ.
                </li>
                <li>1.2. Использование Сайта и/или оформление Заказа означает согласие Пользователя
                    с условиями настоящей Политики.
                </li>
                <li>1.3. В случае несогласия с условиями Политики Пользователь обязан прекратить использование Сайта.</li>
            </ol>

            <h2>2. Персональные данные и состав обрабатываемой информации</h2>
            <ol>
                <li>2.1. Под персональными данными понимается любая информация, относящаяся к прямо или косвенно
                    определённому или определяемому физическому лицу (Пользователю).
                </li>
                <li>2.2. Оператор может обрабатывать следующие данные:
                    <ol>
                        <li>Фамилия, имя (при наличии — отчество);</li>
                        <li>контактный телефон;</li>
                        <li>адрес электронной почты (E-mail);</li>
                        <li>данные, указанные при оформлении заявок и заказов (описание груза, адреса, контактные лица и т.п.);</li>
                        <li>данные, передаваемые автоматически: IP‑адрес, сведения о браузере, тип устройcтва,
                            файлы cookies, технические параметры и статистическая информация о посещениях.
                        </li>
                    </ol>
                </li>
                <li>2.3. Оператор не осуществляет обработку и хранение реквизитов банковских карт Пользователей.
                    Платежи совершаются через платёжных операторов (банки‑эквайеры) по их собственным правилам.
                </li>
            </ol>

            <h2>3. Цели обработки персональных данных</h2>
            <ol>
                <li>3.1. Оказание логистических, транспортных и сопутствующих услуг.</li>
                <li>3.2. Оформление и сопровождение Заказов, взаимодействие с маркетплейсами и перевозчиками.</li>
                <li>3.3. Связь с Пользователем: звонки, сообщения, уведомления по контактным данным.</li>
                <li>3.4. Обработка обращений и запросов Пользователей, поддержка и сервис.</li>
                <li>3.5. Исполнение условий Публичной оферты и иных договорных обязательств.</li>
                <li>3.6. Ведение бухгалтерского и налогового учёта, выполнение требований законодательства.</li>
                <li>3.7. Улучшение качества сервиса, аналитика использования Сайта, защита от мошенничества и злоупотреблений.</li>
            </ol>

            <h2>4. Правовые основания обработки</h2>
            <ol>
                <li>4.1. Обработка персональных данных осуществляется на основании:
                    <ol>
                        <li>согласия Пользователя на обработку его персональных данных;</li>
                        <li>необходимости исполнения договора (Публичной оферты) либо заключения договора по инициативе Пользователя;</li>
                        <li>необходимости исполнения обязанностей Оператора, установленных законодательством РФ;</li>
                        <li>законных интересов Оператора при условии, что это не нарушает права и свободы Пользователя.</li>
                    </ol>
                </li>
            </ol>

            <h2>5. Порядок обработки и хранения персональных данных</h2>
            <ol>
                <li>5.1. Обработка персональных данных осуществляется с использованием автоматизированных и/или
                    неавтоматизированных средств.
                </li>
                <li>5.2. Оператор принимает необходимые и достаточные меры для защиты персональных данных от
                    несанкционированного или случайного доступа, уничтожения, изменения, блокирования, копирования,
                    распространения, а также от иных неправомерных действий третьих лиц.
                </li>
                <li>5.3. Срок обработки и хранения персональных данных — до достижения целей обработки либо
                    до отзыва согласия Пользователя, если иное не предусмотрено законодательством РФ.
                </li>
                <li>5.4. Персональные данные могут храниться в электронном виде (на серверах, облачных системах)
                    и/или в форме документированных записей.
                </li>
            </ol>

            <h2>6. Передача персональных данных третьим лицам</h2>
            <ol>
                <li>6.1. Оператор вправе передавать персональные данные третьим лицам в следующих случаях:
                    <ol>
                        <li>при наличии прямого согласия Пользователя;</li>
                        <li>для исполнения договора и оказания Услуг (в том числе транспортным компаниям, курьерам,
                            маркетплейсам и иным партнёрам);
                        </li>
                        <li>по законным требованиям государственных органов, суда, правоохранительных и контролирующих органов;</li>
                        <li>в иных случаях, предусмотренных законодательством РФ.</li>
                    </ol>
                </li>
                <li>6.2. Третьи лица, получающие персональные данные, обязуются соблюдать конфиденциальность
                    и использовать данные только для целей, для которых они были переданы.</li>
            </ol>

            <h2>7. Файлы cookies и сервисы аналитики</h2>
            <ol>
                <li>7.1. Сайт может использовать файлы cookies и иные технологии (web‑beacons, пиксели) для:
                    <ol>
                        <li>обеспечения корректной работы Сайта;</li>
                        <li>запоминания настроек и предпочтений Пользователя;</li>
                        <li>сбора статистики и аналитики для улучшения качества сервиса;</li>
                        <li>обнаружения и предотвращения технических и мошеннических активностей.</li>
                    </ol>
                </li>
                <li>7.2. Пользователь может ограничить или запретить использование cookies в настройках своего браузера,
                    однако это может повлиять на корректность работы отдельных функций Сайта.
                </li>
            </ol>

            <h2>8. Права Пользователя как субъекта персональных данных</h2>
            <ol>
                <li>8.1. Пользователь имеет право:
                    <ol>
                        <li>получать информацию о наличии у Оператора своих персональных данных;</li>
                        <li>требовать уточнения, блокировки или уничтожения своих персональных данных в случаях,
                            предусмотренных законодательством;
                        </li>
                        <li>отозвать своё согласие на обработку персональных данных;</li>
                        <li>обжаловать действия или бездействие Оператора в уполномоченный орган по защите прав субъектов
                            персональных данных или в суд.
                        </li>
                    </ol>
                </li>
                <li>8.2. Для реализации своих прав Пользователь может направить Оператору письменное обращение
                    по контактам, указанным в разделе 11 настоящей Политики.</li>
            </ol>

            <h2>9. Меры по защите персональных данных</h2>
            <ol>
                <li>9.1. Оператор реализует комплекс правовых, организационных и технических мер по обеспечению
                    безопасности персональных данных.
                </li>
                <li>9.2. Доступ к персональным данным имеют только те сотрудники и подрядчики Оператора,
                    которым он необходим для исполнения их должностных обязанностей и обязательств по договору.
                </li>
                <li>9.3. При выявлении утечки, неправомерного доступа или иных инцидентов информационной безопасности
                    Оператор принимает меры по их устранению и минимизации возможных последствий.</li>
            </ol>

            <h2>10. Заключительные положения</h2>
            <ol>
                <li>10.1. Настоящая Политика является открытым документом и размещается на Сайте по адресу
                    <strong>https://ffideal.ru/privacy.php</strong>.
                </li>
                <li>10.2. Оператор вправе вносить изменения в Политику. Новая редакция вступает в силу с момента
                    её размещения на Сайте, если иное не предусмотрено новой редакцией Политики.
                </li>
                <li>10.3. Продолжение использования Сайта после внесения изменений означает согласие Пользователя
                    с обновлённой редакцией Политики.
                </li>
            </ol>

            <h2>11. Контактные данные Оператора</h2>
            <div class="privacy-footer-block">
                <p><strong>Оператор:</strong> ИП «Абдулханова Марьям Солтанахмедовна»</p>
                <p><strong>ОГРНИП:</strong> 325050000089620</p>
                <p><strong>ИНН:</strong> 050013077700</p>

                <p><strong>Расчётный счёт:</strong> 40802810620000759575</p>
                <p><strong>Банк:</strong> ООО «Банк Точка»</p>
                <p><strong>БИК:</strong> 044525104</p>
                <p><strong>Корреспондентский счёт:</strong> 30101810745374525104</p>

                <p><strong>Адрес для корреспонденции:</strong> Республика Дагестан, г. Хасавюрт, 2-я Совхозная улица</p>


                <p><strong>Телефон:</strong> +7 (995) 222-80-22</p>
                <p><strong>E-mail:</strong> support@ffideal.ru</p>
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
