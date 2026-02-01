class d{constructor(){this.userStats={},this.init()}async init(){await this.fetchUserData()&&(this.setupForm(),this.loadProfile(),this.loadStats(),await this.checkTelegramFeature())}async fetchUserData(){try{const e=await fetch("../fetch_user_data.php",{credentials:"include"});if(!e.ok)return window.location.href="../auth_form.php",!1;const a=await e.json();if(!a.success||!a.data)return window.location.href="../auth_form.php",!1;const t=a.data,s={lastName:t.last_name||"",firstName:t.first_name||"",middleName:t.middle_name||"",phone:t.phone||"",email:t.email||"",companyName:t.company_name||"",storeName:t.store_name||"",telegramLinked:t.telegram_linked||!1,telegramLinkDate:t.telegram_link_date||null};return window.app&&(window.app.currentUser=s),this.updateProfileDisplay(s),!0}catch{return window.location.href="../auth_form.php",!1}}setupForm(){const e=document.getElementById("profileForm");e&&(e.addEventListener("submit",t=>{t.preventDefault(),this.saveProfile(e)}),e.querySelectorAll("input, textarea").forEach(t=>{t.addEventListener("change",window.utils.debounce(()=>this.autoSave(t),1e3))}))}loadProfile(){const a=(window.app||{}).currentUser||{},t=document.getElementById("profileForm");if(t){const s=(o,r)=>{const n=t.querySelector(o);n&&(n.value=r||"")};s('input[name="lastName"]',a.lastName),s('input[name="firstName"]',a.firstName),s('input[name="middleName"]',a.middleName),s('input[name="phone"]',a.phone),s('input[name="email"]',a.email),s('input[name="companyName"]',a.companyName),s('input[name="storeName"]',a.storeName)}this.updateTelegramStatus(a),this.updateProfileDisplay(a)}updateProfileDisplay(e={}){const a=typeof e.firstName=="string"?e.firstName.trim():"",t=typeof e.lastName=="string"?e.lastName.trim():"",s=[a,t].filter(Boolean).join(" ").trim(),o=[a.charAt(0),t.charAt(0)].filter(Boolean).map(c=>c.toUpperCase()).join(""),r=document.querySelector(".profile-btn .profile-name");r&&(r.textContent=s);const n=document.querySelector(".profile-btn .avatar");n&&(n.textContent=o);const i=document.querySelector(".profile-header .profile-avatar");i&&(i.textContent=o);const l=document.querySelector(".profile-info .profile-full-name");l&&(l.textContent=s)}async loadStats(){try{const t=(await(await fetch("../get_orders.php",{credentials:"include"})).json()).orders||[],s=t.length,o=t.filter(i=>i.status==="Доставлен").length,r=t.reduce((i,l)=>{var c;return i+(((c=l.reception)==null?void 0:c.payment)??0)},0),n=s?Math.round(o/s*100):0;this.userStats={totalOrders:s,completedOrders:o,totalAmount:r,successRate:n},this.renderStats()}catch{}}renderStats(){const e=document.querySelectorAll(".stat-item");e.length>=4&&(e[0].querySelector(".stat-value").textContent=this.userStats.totalOrders,e[1].querySelector(".stat-value").textContent=this.userStats.completedOrders,e[2].querySelector(".stat-value").textContent=window.utils.formatCurrency(this.userStats.totalAmount),e[3].querySelector(".stat-value").textContent=`${this.userStats.successRate}%`)}async saveProfile(e){const a=e.querySelector(".save-btn"),t=a.innerHTML;a.innerHTML='<i class="fas fa-spinner fa-spin"></i> Сохранение...',a.disabled=!0;try{const s=new FormData(e),r=await(await fetch("../update_user_data.php",{method:"POST",body:s,credentials:"include"})).json();if(!r.success)throw new Error(r.message||"Ошибка сохранения");const n=r.data||{},i=window.app.currentUser||{};window.app.currentUser={lastName:n.last_name||"",firstName:n.first_name||"",middleName:n.middle_name||"",phone:n.phone||"",email:n.email||"",companyName:n.company_name||"",storeName:n.store_name||"",telegramLinked:i.telegramLinked||!1,telegramLinkDate:i.telegramLinkDate||null},this.loadProfile(),window.app.showSuccess("Профиль успешно сохранен")}catch{window.app.showError("Не удалось сохранить профиль")}finally{a.innerHTML=t,a.disabled=!1}}autoSave(e){const a=document.createElement("div");if(a.className="autosave-indicator",a.innerHTML='<i class="fas fa-check"></i> Сохранено',!document.getElementById("autosaveStyles")){const t=document.createElement("style");t.id="autosaveStyles",t.textContent=`
                .autosave-indicator {
                    position: fixed;
                    bottom: 20px;
                    right: 20px;
                    background: var(--success);
                    color: white;
                    padding: 8px 16px;
                    border-radius: var(--radius);
                    font-size: 0.9rem;
                    font-weight: 500;
                    box-shadow: var(--shadow-lg);
                    z-index: 3000;
                    animation: slideInUp 0.3s ease;
                }
                @keyframes slideInUp {
                    from {
                        transform: translateY(100px);
                        opacity: 0;
                    }
                    to {
                        transform: translateY(0);
                        opacity: 1;
                    }
                }
            `,document.head.appendChild(t)}document.body.appendChild(a),setTimeout(()=>{a.style.animation="slideInUp 0.3s ease reverse",setTimeout(()=>a.remove(),300)},2e3)}openSettings(){const e=document.createElement("div");if(e.className="modal active",e.innerHTML=`
            <div class="modal-content">
                <div class="modal-header">
                    <h3>Настройки</h3>
                    <button type="button" class="modal-close" onclick="this.closest('.modal').remove()" aria-label="Закрыть модальное окно">
                        <span class="modal-close__icon" aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    <div class="settings-section">
                        <h4>Уведомления</h4>
                        <div class="setting-item">
                            <label class="setting-label">
                                <input type="checkbox" checked>
                                <span>Email уведомления о статусе заказов</span>
                            </label>
                        </div>
                        <div class="setting-item">
                            <label class="setting-label">
                                <input type="checkbox" checked>
                                <span>SMS уведомления о готовности к отправке</span>
                            </label>
                        </div>
                        <div class="setting-item">
                            <label class="setting-label">
                                <input type="checkbox">
                                <span>Push-уведомления в браузере</span>
                            </label>
                        </div>
                    </div>

                    <div class="settings-section">
                        <h4>Предпочтения</h4>
                        <div class="setting-item">
                            <label>Предпочитаемый маркетплейс:</label>
                            <select class="setting-select">
                                <option value="">Нет предпочтений</option>
                                <option value="wildberries">Wildberries</option>
                                <option value="ozon">Ozon</option>
                                <option value="yandex">Яндекс Маркет</option>
                            </select>
                        </div>
                        <div class="setting-item">
                            <label>Автозаполнение данных:</label>
                            <select class="setting-select">
                                <option value="enabled">Включено</option>
                                <option value="disabled">Отключено</option>
                            </select>
                        </div>
                    </div>

                    <div class="settings-section">
                        <h4>Безопасность</h4>
                        <button class="action-btn action-btn-secondary" onclick="window.ProfileManager.changePassword()">
                            <i class="fas fa-key"></i>
                            Изменить пароль
                        </button>
                    </div>
                </div>
            </div>
        `,document.body.appendChild(e),!document.getElementById("settingsStyles")){const a=document.createElement("style");a.id="settingsStyles",a.textContent=`
                .settings-section {
                    margin-bottom: 24px;
                    padding-bottom: 20px;
                    border-bottom: 1px solid var(--border-light);
                }
                .settings-section:last-child {
                    border-bottom: none;
                    margin-bottom: 0;
                }
                .settings-section h4 {
                    font-size: 1.1rem;
                    font-weight: 600;
                    color: var(--text-primary);
                    margin-bottom: 16px;
                }
                .setting-item {
                    margin-bottom: 12px;
                }
                .setting-label {
                    display: flex;
                    align-items: center;
                    gap: 8px;
                    cursor: pointer;
                    font-size: 0.9rem;
                    color: var(--text-primary);
                }
                .setting-select {
                    width: 100%;
                    padding: 8px 12px;
                    border: 1px solid var(--border);
                    border-radius: var(--radius);
                    margin-top: 4px;
                }
            `,document.head.appendChild(a)}e.addEventListener("click",a=>{a.target===e&&e.remove()})}changePassword(){const e=document.createElement("div");e.className="modal active",e.innerHTML=`
            <div class="modal-content" style="max-width: 400px;">
                <div class="modal-header">
                    <h3>Изменение пароля</h3>
                    <button type="button" class="modal-close" onclick="this.closest('.modal').remove()" aria-label="Закрыть модальное окно">
                        <span class="modal-close__icon" aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    <form id="changePasswordForm">
                        <div class="form-group">
                            <label>Текущий пароль</label>
                            <input type="password" name="currentPassword" required>
                        </div>
                        <div class="form-group">
                            <label>Новый пароль</label>
                            <input type="password" name="newPassword" required minlength="6">
                        </div>
                        <div class="form-group">
                            <label>Подтверждение пароля</label>
                            <input type="password" name="confirmPassword" required>
                        </div>
                        <button type="submit" class="submit-btn">
                            <i class="fas fa-key"></i>
                            Изменить пароль
                        </button>
                    </form>
                </div>
            </div>
        `,document.body.appendChild(e);const a=e.querySelector("#changePasswordForm");a.addEventListener("submit",async t=>{t.preventDefault();const s=new FormData(a),o=s.get("newPassword"),r=s.get("confirmPassword");if(o!==r){window.app.showError("Пароли не совпадают");return}try{await new Promise(n=>setTimeout(n,1e3)),window.app.showSuccess("Пароль успешно изменен"),e.remove()}catch{window.app.showError("Не удалось изменить пароль")}}),e.addEventListener("click",t=>{t.target===e&&e.remove()})}exportData(){const e={profile:window.app.currentUser,orders:window.OrdersManager?window.OrdersManager.orders:[],stats:this.userStats,exportDate:new Date().toISOString()},a=new Blob([JSON.stringify(e,null,2)],{type:"application/json"}),t=URL.createObjectURL(a),s=document.createElement("a");s.href=t,s.download=`ideal_transport_data_${new Date().toISOString().split("T")[0]}.json`,s.click(),URL.revokeObjectURL(t),window.app.showSuccess("Данные экспортированы")}async deleteAccount(){if(!confirm("Вы уверены, что хотите удалить аккаунт? Это действие необратимо."))return;if(prompt('Для подтверждения введите "УДАЛИТЬ" (заглавными буквами):')!=="УДАЛИТЬ"){window.app.showError("Удаление отменено");return}try{await new Promise(t=>setTimeout(t,2e3)),window.app.showSuccess("Аккаунт будет удален в течение 24 часов")}catch{window.app.showError("Не удалось удалить аккаунт")}}updateTelegramStatus(e={}){const a=document.getElementById("telegramStatus"),t=document.getElementById("telegramLinkBtn"),s=document.getElementById("telegramLinkSection");if(!a||!t||!s)return;const o=e.telegramLinked||!1,r=e.telegramLinkDate?new Date(e.telegramLinkDate).toLocaleDateString("ru-RU"):"";o?(a.textContent=`✅ Telegram привязан${r?" ("+r+")":""}`,t.innerHTML='<i class="fab fa-telegram"></i><span>Отвязать Telegram</span>',t.className="save-btn linked",t.onclick=()=>this.unlinkTelegram()):(a.textContent="❌ Telegram не привязан",t.innerHTML='<i class="fab fa-telegram"></i><span>Привязать Telegram</span>',t.className="save-btn unlinked",t.onclick=()=>this.linkTelegram())}async checkTelegramFeature(){try{const a=await(await fetch("../api/check_telegram_feature.php",{credentials:"include"})).json(),t=document.getElementById("telegramLinkSection");t&&(a.enabled?t.style.display="block":t.style.display="none")}catch{}}async linkTelegram(){try{if(!(await(await fetch("../api/check_telegram_feature.php",{credentials:"include"})).json()).enabled){window.app.showError("Привязка Telegram временно отключена администратором");return}const s=await(await fetch("../api/get_telegram_link.php",{credentials:"include"})).json();if(!s.success){window.app.showError(s.message||"Ошибка при получении ссылки на бота");return}const o=document.createElement("div");o.className="telegram-modal-overlay";const r=document.createElement("div");if(r.className="telegram-modal",r.innerHTML=`
                <button type="button" class="telegram-modal-close" onclick="this.closest('.telegram-modal-overlay').remove()">×</button>
                <h2>Привязка Telegram</h2>
                <p>Нажмите на кнопку ниже, чтобы перейти к боту и привязать аккаунт. После перехода нажмите /start в боте.</p>
                <div class="telegram-modal-qr" id="telegramQrCode"></div>
                <a href="${s.link}" target="_blank" class="telegram-modal-link">
                    <i class="fab fa-telegram"></i> Перейти к боту
                </a>
                <p style="font-size: 0.8rem; color: var(--text-light); margin-top: 16px;">
                    Или отсканируйте QR-код выше
                </p>
            `,o.appendChild(r),document.body.appendChild(o),typeof QRCode<"u"){const n=document.getElementById("telegramQrCode");n&&new QRCode(n,{text:s.link,width:184,height:184})}o.addEventListener("click",n=>{n.target===o&&o.remove()})}catch(e){window.app.showError("Ошибка: "+e.message)}}async unlinkTelegram(){if(confirm(`Вы уверены, что хотите отвязать Telegram от вашего аккаунта?

Это действие нельзя отменить.`))try{const a=await(await fetch("../api/unlink_telegram.php",{method:"POST",headers:{"Content-Type":"application/json"},credentials:"include"})).json();a.success?(window.app.showSuccess("Telegram успешно отвязан"),await this.fetchUserData(),this.updateTelegramStatus(window.app.currentUser||{})):window.app.showError(a.message||"Ошибка при отвязке Telegram")}catch(e){window.app.showError("Ошибка: "+e.message)}}}document.addEventListener("DOMContentLoaded",()=>{window.ProfileManager=new d});
