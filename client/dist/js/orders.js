function z(S){return new Promise((t,e)=>{if(!(window!=null&&window.QRCode)){e(new Error("QRCode library is not available"));return}const a=document.createElement("div");a.style.position="absolute",a.style.left="-9999px",a.style.top="0",a.style.width="220px",a.style.height="220px",a.style.opacity="0",a.style.pointerEvents="none",document.body.appendChild(a);let n=!1;const o=s=>{n||(n=!0,a.parentNode&&a.parentNode.removeChild(a),t(s))},d=s=>{n||(n=!0,a.parentNode&&a.parentNode.removeChild(a),e(s))},u=s=>{try{o(s.toDataURL("image/png"))}catch(p){d(p)}},l=s=>{const p=()=>{o(s.src)},m=()=>{d(new Error("Не удалось загрузить изображение QR-кода"))};if(s.complete&&s.naturalWidth!==0){p();return}s.addEventListener("load",p,{once:!0}),s.addEventListener("error",m,{once:!0})},i=()=>{if(n)return;const s=a.querySelector("canvas, img");if(!s){(typeof window.requestAnimationFrame=="function"?window.requestAnimationFrame.bind(window):m=>setTimeout(m,16))(i);return}s.tagName.toLowerCase()==="canvas"?u(s):l(s)};try{new QRCode(a,{text:S,width:220,height:220,colorDark:"#0f172a",colorLight:"#ffffff"})}catch(s){d(s);return}i()})}const T="+79227048304",P="tel:+79227048304";class Q{constructor(){this.orders=[],this.filteredOrders=[],this.currentTab="active",this.init()}init(){this.setupTabs();const t=document.getElementById("createOrderBtn");t==null||t.addEventListener("click",()=>{this.navigateToScheduleSection()}),this.loadOrders()}navigateToScheduleSection(){var a;typeof((a=window.app)==null?void 0:a.switchSection)=="function"&&window.app.switchSection("schedule");const t=document.getElementById("scheduleSection");t==null||t.scrollIntoView({behavior:"smooth",block:"start"});const e=n=>{n.forEach(o=>{const d=o.dataset.section;d&&o.classList.toggle("active",d==="schedule")})};e(document.querySelectorAll(".nav-link")),e(document.querySelectorAll(".mobile-nav-item"))}setupTabs(){const t=document.querySelectorAll("#ordersSection .tab-btn");t.forEach(e=>{e.addEventListener("click",()=>{const a=e.dataset.tab;this.switchTab(a),t.forEach(n=>n.classList.remove("active")),e.classList.add("active")})})}switchTab(t){this.currentTab=t,this.filterOrders(),this.renderOrders()}async loadOrders(){try{const e=await(await fetch("../get_orders.php",{credentials:"include"})).json();this.orders=e.orders||[],this.filterOrders(),this.renderOrders()}catch{window.app.showError("Не удалось загрузить заказы")}}filterOrders(){this.filteredOrders=this.orders.filter(t=>this.currentTab==="active"?!["Доставлен","Отменен","Возвращен"].includes(t.status):this.currentTab==="archive"?["Доставлен","Отменен","Возвращен"].includes(t.status):!0)}canDeleteOrder(t){if(!t)return!1;const e=["Выгрузите товар"],a=(t.status||"").trim();return e.includes(a)}getOrderMarketplaces(t){var u;const e=[];if(!t)return e;const a={wildberries:"Wildberries",ozon:"Ozon"},n=l=>{if(l==null)return;const i=typeof l=="string"?l.trim():String(l).trim();if(!i||i.toLowerCase()==="null")return;const s=i.toLowerCase(),p=a[s]||i;e.some(m=>m.toLowerCase()===p.toLowerCase())||e.push(p)},o=l=>{if(Array.isArray(l)){l.forEach(o);return}if(l!=null){if(typeof l=="string"){const i=l.trim();if(!i)return;if(i.startsWith("[")&&i.endsWith("]"))try{const s=JSON.parse(i);o(s);return}catch{}i.split(/[\n,;]+/).forEach(s=>n(s));return}n(l)}},d=((u=t.schedule)==null?void 0:u.marketplace)??t.schedule_marketplace??null;return o(d),e.length||(t.marketplace_wildberries&&n("Wildberries"),t.marketplace_ozon&&n("Ozon")),e}renderOrders(){const t=document.getElementById("ordersGrid");if(t){if(this.filteredOrders.length===0){t.innerHTML=`
                <div class="empty-state">
                    <i class="fas fa-box-open"></i>
                    <h3>Нет заказов</h3>
                    <p>${this.currentTab==="active"?"У вас нет активных заказов":"Архив заказов пуст"}</p>
                </div>
            `;return}if(t.innerHTML=this.filteredOrders.map(e=>{var x,k,_,y,C,E,$,O,q,L,M,D,R,A;const a=this.getStatusClass(e.status),n=this.getOrderMarketplaces(e),o=n.length?n.join(", "):"—",d=this.renderPaymentRow(e);((x=e.route)==null?void 0:x.id)??e.route_id??((k=e.schedule)==null||k.route_id),(_=e.route)!=null&&_.warehouse_label;const u=((y=e.schedule)==null?void 0:y.city)||"—",l=((C=e.schedule)==null?void 0:C.warehouses)||"—",i=`${u} → ${l}`,s=((E=e.route)==null?void 0:E.departure_date)??(($=e.schedule)==null?void 0:$.accept_date)??((O=e.schedule)==null?void 0:O.delivery_date)??null,p=((q=e.schedule)==null?void 0:q.delivery_date)??((L=e.route)==null?void 0:L.departure_date)??((M=e.schedule)==null?void 0:M.accept_date)??null,m=window.utils.formatShortDate(s),c=window.utils.formatShortDate(p),h=((D=e.reception)==null?void 0:D.packaging_type)??e.packaging_type,w=window.utils.formatPackagingSummary(h,(R=e.reception)==null?void 0:R.boxes),r=window.utils.formatCurrency(((A=e.reception)==null?void 0:A.payment)??0),f=`${w} · ${r}`,b=`
                <button type="button" class="action-btn order-details-btn" data-order-id="${e.order_id}">
                    <i class="fas fa-info-circle"></i>
                    Детали заказа
                </button>
            `,v=`
                <div class="order-header-buttons">
                    ${this.renderOrderActions(e).join("")}
                    ${b}
                </div>
            `;return`
                <div class="order-card" data-id="${e.order_id}">
                    <div class="order-header">
                        <div class="order-id">Заказ #${e.order_id}</div>
                        <div class="order-header-actions">
                            <div class="order-status ${a}">${e.status}</div>
                            ${v}
                        </div>
                    </div>

                    <div class="order-info">
                        <div class="order-info-row order-info-dates">
                            <span class="order-info-label">Выезд:</span>
                            <span class="order-info-value">${m}</span>
                            <span class="order-info-separator">/</span>
                            <span class="order-info-label">Сдача:</span>
                            <span class="order-info-value">${c}</span>
                        </div>
                        <div class="order-info-row order-info-packaging">
                            <span class="order-info-value">${f}</span>
                        </div>
                        <div class="order-info-row order-info-direction">
                            <span class="order-info-label">Направление:</span>
                            <span class="order-info-value">${i}</span>
                        </div>
                        <div class="order-info-row order-info-marketplaces">
                            <span class="order-info-label">Маркетплейсы:</span>
                            <span class="order-info-value">${o}</span>
                        </div>
                        ${d}
                    </div>
                </div>
            `}).join(""),t.querySelectorAll(".order-card").forEach(e=>{var n;e.addEventListener("click",o=>{if(!o.target.closest(".action-btn")&&!o.target.closest(".pay-order-btn")){const d=parseInt(e.dataset.id);this.showOrderDetails(d)}});const a=e.querySelector(".order-details-btn");a==null||a.addEventListener("click",o=>{o.stopPropagation();const d=parseInt(a.dataset.orderId||e.dataset.id,10);this.showOrderDetails(d)}),(n=e.querySelectorAll(".pay-order-btn"))==null||n.forEach(o=>{o.addEventListener("click",d=>{d.stopPropagation();const u=parseInt(o.dataset.orderId,10);this.openPaymentModal(u)})})}),!document.getElementById("emptyStateStyles")){const e=document.createElement("style");e.id="emptyStateStyles",e.textContent=`
                .empty-state {
                    text-align: center;
                    padding: 60px 20px;
                    color: var(--text-secondary);
                }
                .empty-state i {
                    font-size: 3rem;
                    margin-bottom: 16px;
                    color: var(--text-light);
                }
                .empty-state h3 {
                    font-size: 1.3rem;
                    margin-bottom: 8px;
                    color: var(--text-primary);
                }
                .empty-state p {
                    font-size: 1rem;
                }
                .order-info-payment {
                    display: flex;
                    align-items: center;
                    gap: 12px;
                    flex-wrap: wrap;
                }
                .order-info-payment .order-info-value {
                    display: flex;
                    align-items: center;
                    gap: 12px;
                    flex-wrap: wrap;
                }
                .order-info-payment .pay-status-paid {
                    color: #16a34a;
                    font-weight: 600;
                    display: inline-flex;
                    align-items: center;
                    gap: 6px;
                    padding: 4px 12px;
                    background: rgba(34, 197, 94, 0.1);
                    border-radius: 12px;
                    font-size: 13px;
                }
                .order-info-payment .pay-status-pending {
                    color: #d97706;
                    font-weight: 600;
                    display: inline-flex;
                    align-items: center;
                    gap: 6px;
                    padding: 4px 12px;
                    background: rgba(251, 191, 36, 0.1);
                    border-radius: 12px;
                    font-size: 13px;
                }
                .order-info-payment .pay-status-cash {
                    color: #64748b;
                    font-weight: 600;
                    display: inline-flex;
                    align-items: center;
                    gap: 6px;
                    padding: 4px 12px;
                    background: rgba(148, 163, 184, 0.1);
                    border-radius: 12px;
                    font-size: 13px;
                }
                .pay-order-btn {
                    display: inline-flex;
                    align-items: center;
                    justify-content: center;
                    gap: 6px;
                    padding: 8px 16px;
                    background: linear-gradient(135deg, #28C76F 0%, #22A55E 100%);
                    color: #ffffff;
                    border: none;
                    border-radius: 10px;
                    font-size: 14px;
                    font-weight: 600;
                    cursor: pointer;
                    transition: all 0.3s ease;
                    box-shadow: 0 4px 12px rgba(40, 199, 111, 0.25);
                }
                .pay-order-btn:hover {
                    transform: translateY(-2px);
                    box-shadow: 0 6px 20px rgba(40, 199, 111, 0.35);
                    background: linear-gradient(135deg, #22A55E 0%, #1E8E4F 100%);
                }
                .pay-order-btn:active {
                    transform: translateY(0);
                }
                .pay-order-btn svg {
                    flex-shrink: 0;
                }
            `,document.head.appendChild(e)}}}getStatusClass(t){return{"Ожидает выгрузки":"status-pending","В обработке":"status-processing","Готов к отправке":"status-ready","В пути":"status-transit",Доставлен:"status-delivered",Отменен:"status-cancelled"}[t]||"status-unknown"}renderPaymentRow(t){let e="";t.sbp_payment_type?e=t.sbp_payment_type:t.reception&&t.reception.payment_type?e=t.reception.payment_type:t.payment_type?e=t.payment_type:e="cash",t.sbp_payment_url;const a=(t.sbp_payment_status||"").toLowerCase();let n="",o="";e==="sbp"?(n=a==="paid"?"Оплачено":"Не оплачено",o=a==="paid"?"pay-status-paid":"pay-status-pending"):(n=a==="paid"?"Оплачено":"Ожидает оплаты при приёмке",o=a==="paid"?"pay-status-paid":"pay-status-cash");let d="";return e==="sbp"&&a!=="paid"&&(d=`<button type="button" class="pay-order-btn" data-order-id="${t.order_id}">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                    <rect x="2" y="5" width="20" height="14" rx="2"/>
                    <line x1="2" y1="10" x2="22" y2="10"/>
                </svg>
                Оплатить
            </button>`),`
            <div class="order-info-row order-info-payment">
                <span class="order-info-label">Оплата (${e==="sbp"?"СБП":"Наличные"}):</span>
                <span class="order-info-value">
                    <span class="${o}">${n}</span>
                    ${d}
                </span>
            </div>
        `}renderOrderActions(t){const e=[];return["Доставлен","Отменен"].includes(t.status)||e.push(`<button class="action-btn action-btn-secondary" onclick="window.OrdersManager.showQR('${t.qr_code}', ${t.order_id})">
                <i class="fas fa-qrcode"></i>
                QR-код / Печать
            </button>`),t.tracking_number&&e.push(`<button class="action-btn action-btn-secondary" onclick="window.OrdersManager.trackOrder('${t.tracking_number}')">
                <i class="fas fa-map-marker-alt"></i>
                Отследить
            </button>`),t.status==="Ожидает выгрузки"&&e.push(`<button class="action-btn action-btn-secondary" onclick="window.OrdersManager.cancelOrder(${t.order_id})">
                <i class="fas fa-times"></i>
                Отменить
            </button>`),this.canDeleteOrder(t)&&e.push(`<button class="action-btn order-delete-btn" onclick="window.OrdersManager.deleteOrder(${t.order_id}, event)">
                <i class="fas fa-trash"></i>
                Удалить
            </button>`),e}showOrderDetails(t){var g,v,x,k,_;const e=this.orders.find(y=>y.order_id===t);if(!e)return;const a=this.getOrderMarketplaces(e),n=a.length?a.join(", "):"—",o=document.getElementById("orderDetailsModal"),d=document.getElementById("orderDetailsContent");if(!d)return;const u=this.renderDetailActions(e),l=u.trim().length>0,i=e.schedule||{},s=i.accept_date||"",p=s?window.utils.formatDate(s):"",m=()=>p?`Будет ${p} после 20:00`:"—",c=y=>{($=>{if(!$)return!1;const O=String($).trim();return O!==""&&O!=="1"})(i.driver_name)?i.driver_name:m();const E=String(y).trim();return E!==""&&E!=="1"},h=c(i.driver_name)?i.driver_name:m(),w=c(i.driver_phone)?i.driver_phone:T,r=c(i.driver_phone)?`tel:${i.driver_phone}`:P,f=c(i.car_brand)?i.car_brand:m(),b=c(i.car_number)?i.car_number:m();if(d.innerHTML=`
            <div class="order-details">
                <div class="details-header">
                    <h4>Заказ #${e.order_id}</h4>
                    <span class="order-status ${this.getStatusClass(e.status)}">${e.status}</span>
                </div>

                <div class="details-groups">
                    <section class="details-group">
                        <h5>Основная информация</h5>
                        <ul class="details-list">
                            <li class="details-list-item">
                                <span class="details-label">Дата создания</span>
                                <span class="details-value">${window.utils.formatDate(e.order_date)}</span>
                            </li>
                            <li class="details-list-item">
                                <span class="details-label">Компания</span>
                                <span class="details-value">${e.company_name}</span>
                            </li>
                            <li class="details-list-item">
                                <span class="details-label">Магазин</span>
                                <span class="details-value">${e.store_name}</span>
                            </li>
                            <li class="details-list-item">
                                <span class="details-label">Тип упаковки</span>
                                <span class="details-value">${e.packaging_type||"—"}</span>
                            </li>
                            <li class="details-list-item">
                                <span class="details-label">Количество</span>
                                <span class="details-value">${((g=e.reception)==null?void 0:g.boxes)??0} шт.</span>
                            </li>
                            <li class="details-list-item">
                                <span class="details-label">Стоимость</span>
                                <span class="details-value">${window.utils.formatCurrency(((v=e.reception)==null?void 0:v.payment)??0)}</span>
                            </li>
                        </ul>
                    </section>

                    <section class="details-group">
                        <h5>Доставка</h5>
                        <ul class="details-list">
                            <li class="details-list-item">
                                <span class="details-label">Маршрут</span>
                                <span class="details-value">${((x=e.schedule)==null?void 0:x.city)||"—"} → ${((k=e.schedule)==null?void 0:k.warehouses)||"—"}</span>
                            </li>
                            <li class="details-list-item">
                                <span class="details-label">Дата выезда</span>
                                <span class="details-value">${p||"—"}</span>
                            </li>
                            <li class="details-list-item">
                                <span class="details-label">Дата сдачи</span>
                                <span class="details-value">${window.utils.formatDate((_=e.schedule)==null?void 0:_.delivery_date)}</span>
                            </li>
                            <li class="details-list-item">
                                <span class="details-label">Маркетплейсы</span>
                                <span class="details-value">${n}</span>
                            </li>
                            ${e.tracking_number?`
                                <li class="details-list-item">
                                    <span class="details-label">Трек-номер</span>
                                    <span class="details-value">${e.tracking_number}</span>
                                </li>
                            `:""}
                        </ul>
                    </section>

                    <section class="details-group">
                        <h5>Водитель</h5>
                        <ul class="details-list">
                            <li class="details-list-item">
                                <span class="details-label">Имя</span>
                                <span class="details-value">${h}</span>
                            </li>
                            <li class="details-list-item">
                                <span class="details-label">Телефон</span>
                                <span class="details-value"><a href="${r}">${w}</a></span>
                            </li>
                            <li class="details-list-item">
                                <span class="details-label">Марка авто</span>
                                <span class="details-value">${f}</span>
                            </li>
                            <li class="details-list-item">
                                <span class="details-label">Номер авто</span>
                                <span class="details-value">${b}</span>
                            </li>
                        </ul>
                    </section>

                    ${e.comment?`
                        <section class="details-group">
                            <h5>Комментарий</h5>
                            <p class="comment-text">${e.comment}</p>
                        </section>
                    `:""}

                </div>

                ${l?`
                    <div class="modal-actions">
                        ${u}
                    </div>
                `:""}
            </div>
        `,!document.getElementById("orderDetailsStyles")){const y=document.createElement("style");y.id="orderDetailsStyles",y.textContent=`
                .order-details {
                    display: flex;
                    flex-direction: column;
                    gap: 16px;
                }
                .details-header {
                    display: flex;
                    justify-content: space-between;
                    align-items: center;
                    padding-bottom: 16px;
                    border-bottom: 1px solid var(--border-light);
                }
                .details-header h4 {
                    font-size: 1.3rem;
                    font-weight: 700;
                    color: var(--text-primary);
                }
                .details-groups {
                    display: grid;
                    grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
                    gap: 16px;
                    align-items: start;
                }
                .details-group {
                    display: flex;
                    flex-direction: column;
                    gap: 8px;
                }
                .details-list {
                    list-style: none;
                    margin: 0;
                    padding: 0;
                    display: flex;
                    flex-direction: column;
                    gap: 4px;
                }
                .details-list-item {
                    display: flex;
                    align-items: flex-start;
                    justify-content: space-between;
                    gap: 12px;
                    padding: 6px 0;
                    border-bottom: 1px solid rgba(0, 0, 0, 0.08);
                }
                .details-list-item:last-child {
                    border-bottom: none;
                }
                .details-label {
                    font-size: 0.9rem;
                    color: var(--text-secondary);
                    font-weight: 500;
                    flex: 0 0 140px;
                    text-align: left;
                }
                .details-label::after {
                    content: ':';
                    margin-left: 4px;
                    color: var(--text-secondary);
                }
                .details-value {
                    font-size: 0.95rem;
                    color: var(--text-primary);
                    font-weight: 500;
                    line-height: 1.45;
                    flex: 1;
                    text-align: right;
                    word-break: break-word;
                    overflow-wrap: anywhere;
                }
                .details-value a {
                    color: var(--accent, var(--primary));
                    text-decoration: none;
                }
                .details-value a:hover {
                    text-decoration: underline;
                }
                .modal-actions {
                    display: flex;
                    flex-wrap: wrap;
                    gap: 12px;
                    justify-content: flex-end;
                    margin-top: 16px;
                    padding-top: 16px;
                    border-top: 1px solid var(--border-light);
                }
                .modal-actions .action-btn {
                    flex: 1 1 auto;
                    min-width: 160px;
                }
                .details-group h5 {
                    font-size: 1rem;
                    font-weight: 600;
                    color: var(--text-primary);
                    margin-bottom: 10px;
                    padding-bottom: 4px;
                    border-bottom: 1px solid var(--border-light);
                }
                .comment-text {
                    background: var(--bg-secondary);
                    padding: 12px;
                    border-radius: var(--radius);
                    font-style: italic;
                    color: var(--text-secondary);
                }
                .status-pending { background: #fef3c7; color: #92400e; }
                .status-processing { background: #dbeafe; color: #1e40af; }
                .status-ready { background: #dcfce7; color: #166534; }
                .status-transit { background: #e0e7ff; color: #3730a3; }
                .status-delivered { background: #f0fdf4; color: #15803d; }
                .status-cancelled { background: #fef2f2; color: #991b1b; }
                @media (min-width: 769px) {
                    .order-details {
                        gap: 12px;
                    }
                    .details-header {
                        padding-bottom: 12px;
                    }
                    .details-header .order-status {
                        border: 1px solid #dcdcdc;
                        border-radius: 8px;
                        padding: 6px 14px;
                        background-clip: padding-box;
                    }
                    .details-list-item {
                        padding: 4px 0;
                    }
                    .modal-actions {
                        padding-top: 12px;
                    }
                }
                @media (max-width: 600px) {
                    .order-details {
                        gap: 12px;
                    }
                    .details-header {
                        flex-direction: column;
                        align-items: flex-start;
                        gap: 8px;
                        padding-bottom: 12px;
                    }
                    .details-header h4 {
                        font-size: 1.15rem;
                    }
                    .details-groups {
                        grid-template-columns: 1fr;
                        gap: 12px;
                    }
                    .details-group {
                        gap: 6px;
                    }
                    .details-list {
                        gap: 2px;
                    }
                    .details-list-item {
                        flex-direction: column;
                        align-items: flex-start;
                        padding: 4px 0;
                        gap: 6px;
                    }
                    .details-label {
                        flex: 0 0 auto;
                        text-align: left;
                        font-size: 0.85rem;
                    }
                    .details-label::after {
                        display: none;
                    }
                    .details-value {
                        width: 100%;
                        text-align: left;
                        font-size: 0.9rem;
                    }
                    .modal-actions {
                        flex-direction: column;
                        align-items: stretch;
                        gap: 8px;
                        margin-top: 12px;
                        padding-top: 12px;
                    }
                    .modal-actions .action-btn {
                        width: 100%;
                    }
                }
                @media (min-width: 601px) and (max-width: 768px) {
                    .order-details {
                        gap: 12px;
                    }
                    .details-header {
                        flex-direction: column;
                        align-items: flex-start;
                        gap: 8px;
                        padding-bottom: 12px;
                    }
                    .details-header h4 {
                        font-size: 1.15rem;
                    }
                    .details-groups {
                        grid-template-columns: 1fr;
                        gap: 12px;
                    }
                    .details-group {
                        gap: 6px;
                    }
                    .details-list {
                        gap: 2px;
                    }
                    .details-list-item {
                        flex-direction: column;
                        align-items: flex-start;
                        padding: 4px 0;
                        gap: 6px;
                    }
                    .details-label {
                        flex: 0 0 auto;
                        text-align: left;
                        font-size: 0.85rem;
                    }
                    .details-label::after {
                        display: none;
                    }
                    .details-value {
                        width: 100%;
                        text-align: left;
                        font-size: 0.9rem;
                    }
                    .modal-actions {
                        flex-direction: column;
                        align-items: stretch;
                        gap: 8px;
                        margin-top: 12px;
                        padding-top: 12px;
                    }
                    .modal-actions .action-btn {
                        width: 100%;
                    }
                }
            `,document.head.appendChild(y)}window.app.openModal(o)}renderDetailActions(t){const e=[];return t.tracking_number&&e.push(`
                <button class="action-btn action-btn-secondary" onclick="window.OrdersManager.trackOrder('${t.tracking_number}')">
                    <i class="fas fa-map-marker-alt"></i>
                    Отследить
                </button>
            `),t.status==="Ожидает выгрузки"&&e.push(`
                <button class="action-btn action-btn-secondary" onclick="window.OrdersManager.cancelOrder(${t.order_id})">
                    <i class="fas fa-times"></i>
                    Отменить заказ
                </button>
            `),e.join("")}showQR(t,e){const a=document.createElement("div");a.className="modal active",a.setAttribute("role","dialog"),a.setAttribute("aria-modal","true"),a.setAttribute("aria-label",`QR-код заказа №${e}`),a.innerHTML=`
            <div class="modal-content modal-content--compact qr-modal">
                <div class="modal-header">
                    <div class="modal-title">
                        <span class="modal-eyebrow">Заявка оформлена</span>
                        <h3>Заказ №${e}</h3>
                    </div>
                    <button type="button" class="modal-close" data-action="close-modal" aria-label="Закрыть модальное окно">
                        <span class="modal-close__icon" aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    <div class="qr-preview">
                        <div class="qr-preview__glow"></div>
                        <div class="qr-code" id="qrCodeModal" aria-hidden="true"></div>
                    </div>
                    <p class="qr-message">Готово! Покажите QR-код сотруднику при сдаче товара.</p>
                    <div class="qr-hint">
                        <i class="fas fa-mobile-alt" aria-hidden="true"></i>
                        <span>Сохраните изображение, чтобы быстро найти его даже без доступа в интернет.</span>
                    </div>
                </div>
                <div class="modal-footer qr-actions">
                    <button type="button" class="action-btn action-btn-secondary qr-action-print">
                        <i class="fas fa-print"></i>
                        Распечатать
                    </button>
                    <button type="button" class="action-btn action-btn-primary qr-action-download">
                        <i class="fas fa-download"></i>
                        Сохранить
                    </button>
                    <button type="button" class="action-btn action-btn-secondary qr-action-close" data-action="close-modal">
                        <i class="fas fa-times-circle"></i>
                        Закрыть
                    </button>
                </div>
            </div>
        `;const n=a.querySelector(".qr-modal"),o=()=>{if(!n)return;const r=window.matchMedia("(max-width: 480px)").matches||window.innerHeight<700;n.classList.toggle("qr-modal--mobile",r)},d=()=>{a.isConnected&&(document.removeEventListener("keydown",u),window.removeEventListener("resize",o),a.remove(),document.querySelector(".modal.active")||document.body.classList.remove("modal-open"))},u=r=>{(r.key==="Escape"||r.key==="Esc")&&(r.preventDefault(),d())};a.addEventListener("click",r=>{r.target===a&&d()}),document.body.appendChild(a),document.body.classList.add("modal-open"),document.addEventListener("keydown",u),o(),window.addEventListener("resize",o),a.querySelectorAll('[data-action="close-modal"]').forEach(r=>{r.addEventListener("click",d)});const i=()=>{const r=a.querySelector(".modal-close");r&&r.focus()};typeof queueMicrotask=="function"?queueMicrotask(i):setTimeout(i,0);let s="",p=null,m=null;const c=document.getElementById("qrCodeModal");c&&c.setAttribute("aria-hidden","true"),window.QRCode?m=z(t).then(r=>{if(r&&(s=r,c&&c.isConnected)){const f=document.createElement("img");f.src=r,f.alt=`QR-код для заказа №${e}`,f.setAttribute("decoding","async"),f.classList.add("qr-code__image"),c.innerHTML="",c.classList.add("qr-code--ready"),c.appendChild(f),c.removeAttribute("aria-hidden")}return r}).catch(r=>(p=r,c&&c.isConnected&&(c.textContent="Не удалось сгенерировать QR-код",c.removeAttribute("aria-hidden")),null)):(p=new Error("QRCode library is not available"),c&&c.isConnected&&(c.textContent="Не удалось сгенерировать QR-код",c.removeAttribute("aria-hidden")),m=Promise.resolve(null));const h=a.querySelector(".qr-action-print");h==null||h.addEventListener("click",async()=>{var f,b,g;if(!m&&!s){(f=window.app)!=null&&f.showError&&window.app.showError("Не удалось подготовить QR-код для печати");return}h.disabled=!0;const r=window.open("","_blank");if(!r){h.disabled=!1,(b=window.app)!=null&&b.showError&&window.app.showError("Не удалось открыть окно для печати");return}try{const v=s||await m;if(!v)throw p||new Error("QR-код недоступен");s=v,r.document.write(`
                    <html>
                        <head>
                            <title>Печать QR-кода</title>
                            <style>
                                body { margin: 0; display: flex; align-items: center; justify-content: center; height: 100vh; }
                                img { max-width: 100%; max-height: 100%; }
                            </style>
                        </head>
                        <body>
                            <img id="qrPrintImage" src="${v}" alt="QR Code" />
                        </body>
                    </html>
                `),r.document.close();const x=()=>{r.focus(),r.print()},k=r.document.getElementById("qrPrintImage");k?k.complete?x():k.addEventListener("load",x,{once:!0}):x(),r.addEventListener("afterprint",()=>{r.close()},{once:!0})}catch{r.close(),(g=window.app)!=null&&g.showError&&window.app.showError("Не удалось подготовить QR-код для печати")}finally{h.disabled=!1}});const w=a.querySelector(".qr-action-download");w==null||w.addEventListener("click",async()=>{var r,f;if(!m&&!s){(r=window.app)!=null&&r.showError&&window.app.showError("Не удалось подготовить QR-код для сохранения");return}w.disabled=!0;try{const b=s||await m;if(!b)throw p||new Error("QR-код недоступен");s=b;const g=document.createElement("a");g.href=b,g.download=`order-${e}-qr.png`,document.body.appendChild(g),g.click(),document.body.removeChild(g)}catch{(f=window.app)!=null&&f.showError&&window.app.showError("Не удалось подготовить QR-код для сохранения")}finally{w.disabled=!1}})}trackOrder(t){const e={number:t,status:"В пути",location:"Сортировочный центр Ростов-на-Дону",lastUpdate:new Date,events:[{date:"2025-01-10 09:00",event:"Заказ принят к обработке",location:"Махачкала"},{date:"2025-01-10 14:30",event:"Товар упакован",location:"Махачкала"},{date:"2025-01-11 08:15",event:"Отправлен с сортировочного центра",location:"Махачкала"},{date:"2025-01-12 16:45",event:"Прибыл в сортировочный центр",location:"Ростов-на-Дону"},{date:"2025-01-13 10:20",event:"В пути на склад назначения",location:"Москва"}]};this.showTrackingModal(e)}showTrackingModal(t){const e=document.createElement("div");if(e.className="modal active",e.innerHTML=`
            <div class="modal-content">
                <div class="modal-header">
                    <h3>Отслеживание заказа</h3>
                    <button type="button" class="modal-close" onclick="this.closest('.modal').remove()" aria-label="Закрыть модальное окно">
                        <span class="modal-close__icon" aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    <div class="tracking-info">
                        <div class="tracking-header">
                            <div class="tracking-number">Трек-номер: ${t.number}</div>
                            <div class="tracking-status">${t.status}</div>
                        </div>
                        <div class="tracking-location">
                            <i class="fas fa-map-marker-alt"></i>
                            Текущее местоположение: ${t.location}
                        </div>
                        <div class="tracking-updated">
                            Обновлено: ${window.utils.formatDateTime(t.lastUpdate)}
                        </div>
                    </div>

                    <div class="tracking-timeline">
                        <h4>История перемещений</h4>
                        <div class="timeline">
                            ${t.events.map((a,n)=>`
                                <div class="timeline-item ${n===0?"active":""}">
                                    <div class="timeline-dot"></div>
                                    <div class="timeline-content">
                                        <div class="timeline-date">${a.date}</div>
                                        <div class="timeline-event">${a.event}</div>
                                        <div class="timeline-location">${a.location}</div>
                                    </div>
                                </div>
                            `).join("")}
                        </div>
                    </div>
                </div>
            </div>
        `,document.body.appendChild(e),!document.getElementById("trackingStyles")){const a=document.createElement("style");a.id="trackingStyles",a.textContent=`
                .tracking-info {
                    background: var(--bg-secondary);
                    padding: 16px;
                    border-radius: var(--radius);
                    margin-bottom: 20px;
                }
                .tracking-header {
                    display: flex;
                    justify-content: space-between;
                    align-items: center;
                    margin-bottom: 8px;
                }
                .tracking-number {
                    font-weight: 600;
                    color: var(--text-primary);
                }
                .tracking-status {
                    background: var(--primary);
                    color: white;
                    padding: 4px 12px;
                    border-radius: 12px;
                    font-size: 0.8rem;
                    font-weight: 600;
                }
                .tracking-location {
                    color: var(--text-secondary);
                    margin-bottom: 4px;
                }
                .tracking-location i {
                    margin-right: 6px;
                    color: var(--primary);
                }
                .tracking-updated {
                    font-size: 0.8rem;
                    color: var(--text-light);
                }
                .tracking-timeline h4 {
                    font-size: 1rem;
                    font-weight: 600;
                    margin-bottom: 16px;
                    color: var(--text-primary);
                }
                .timeline {
                    position: relative;
                }
                .timeline::before {
                    content: '';
                    position: absolute;
                    left: 15px;
                    top: 0;
                    bottom: 0;
                    width: 2px;
                    background: var(--border);
                }
                .timeline-item {
                    position: relative;
                    padding-left: 40px;
                    margin-bottom: 20px;
                }
                .timeline-dot {
                    position: absolute;
                    left: 8px;
                    top: 4px;
                    width: 14px;
                    height: 14px;
                    border-radius: 50%;
                    background: var(--border);
                    border: 3px solid white;
                }
                .timeline-item.active .timeline-dot {
                    background: var(--primary);
                }
                .timeline-date {
                    font-size: 0.8rem;
                    color: var(--text-secondary);
                    margin-bottom: 2px;
                }
                .timeline-event {
                    font-weight: 500;
                    color: var(--text-primary);
                    margin-bottom: 2px;
                }
                .timeline-location {
                    font-size: 0.8rem;
                    color: var(--text-light);
                }
            `,document.head.appendChild(a)}e.addEventListener("click",a=>{a.target===e&&e.remove()})}async deleteOrder(t,e){var u,l;(u=e==null?void 0:e.stopPropagation)==null||u.call(e),(l=e==null?void 0:e.preventDefault)==null||l.call(e);const a=i=>{var s;(s=window.app)!=null&&s.showError?window.app.showError(i):alert(i)},n=i=>{var s;(s=window.app)!=null&&s.showSuccess?window.app.showSuccess(i):alert(i)},o=this.orders.find(i=>i.order_id===t);if(!o){a("Заказ не найден");return}if(!this.canDeleteOrder(o)){a("Удаление возможно только до выгрузки товара");return}if(confirm("Вы уверены, что хотите удалить этот заказ?"))try{const i=await fetch("../delete_order.php",{method:"POST",body:JSON.stringify({order_id:t}),headers:{"Content-Type":"application/json"},credentials:"include"});let s;try{s=await i.json()}catch{throw new Error("Некорректный ответ сервера")}if(!i.ok||!s.success)throw new Error((s==null?void 0:s.message)||"Не удалось удалить заказ");this.orders=this.orders.filter(p=>p.order_id!==t),this.filterOrders(),this.renderOrders(),n((s==null?void 0:s.message)||"Заказ удалён")}catch(i){a(i.message||"Не удалось удалить заказ")}}async cancelOrder(t){if(confirm("Вы уверены, что хотите отменить этот заказ?"))try{const a=this.orders.find(n=>n.order_id===t);a&&(a.status="Отменен",this.filterOrders(),this.renderOrders(),window.app.showSuccess("Заказ успешно отменен"))}catch{window.app.showError("Не удалось отменить заказ")}}async openPaymentModal(t){var e,a,n,o;if(typeof window.showSuccessModal!="function"){(e=window.app)==null||e.showError("Ошибка открытия окна оплаты");return}try{const u=await(await fetch(`/get_orders.php?order_id=${t}`)).json();if(!u.success||!u.orders||u.orders.length===0)throw new Error("Не удалось загрузить данные заказа");const l=u.orders[0],i=l.qr_code||"",s=((a=l.reception)==null?void 0:a.payment)||l.payment_amount||0,p=l.sbp_payment_type||((n=l.reception)==null?void 0:n.payment_type)||"cash",m=l.sbp_payment_qr||"",c=l.sbp_payment_url||"",h=l.sbp_payment_external_id||"";window.showSuccessModal(i,s,p,m,c,null,h)}catch(d){(o=window.app)==null||o.showError("Не удалось открыть окно оплаты: "+d.message)}}}document.addEventListener("DOMContentLoaded",()=>{window.OrdersManager=new Q});
