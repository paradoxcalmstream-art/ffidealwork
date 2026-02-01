class u{constructor(){this.ALL_MARKETPLACE="all",this.UNASSIGNED_MARKETPLACE="__unassigned",this.tariffs={},this.marketplaceTariffs={},this.marketplaceOptions=[],this.currentMarketplace=this.ALL_MARKETPLACE,this.currentCity="",this.hasLoaded=!1,this.isLoading=!1,this.elements={cityTabs:document.getElementById("cityTabs"),tableContainer:document.getElementById("tariffsTable"),marketplaceSelect:document.getElementById("tariffsMarketplaceFilter")},this.init()}init(){this.setupEventListeners(),this.loadTariffs()}setupEventListeners(){const{marketplaceSelect:e}=this.elements;e&&e.addEventListener("change",t=>{this.handleMarketplaceChange(t.target.value)})}async loadTariffs(e,t){var o;if(typeof e=="string"&&typeof t=="string")return this.fetchSingleTariff(e,t);if(this.isLoading)return;const s=e===!0||typeof e=="object"&&e!==null&&e.force===!0;if(this.hasLoaded&&!s){this.renderTariffs();return}this.isLoading=!0;const r=this.currentMarketplace,a=this.currentCity;this.hasLoaded||this.showLoadingState();try{const f=await(await fetch("../tariffs/fetch_tariffs.php")).json();if(!f.success)throw new Error(f.message||"Сервер вернул ошибку");this.processTariffsData(f.data||{});const d=this.marketplaceOptions.some(c=>c.value===r);this.currentMarketplace=d?r:this.ALL_MARKETPLACE;const l=this.getTariffsByMarketplace(this.currentMarketplace);this.currentCity=a&&l[a]?a:"",this.renderTariffs(),this.hasLoaded=!0}catch(n){this.hasLoaded||this.showErrorState(n==null?void 0:n.message),(o=window.app)!=null&&o.showError&&window.app.showError("Не удалось загрузить тарифы")}finally{this.isLoading=!1}}async fetchSingleTariff(e,t){var s;const i=`../get_tariff.php?city=${encodeURIComponent(e)}&warehouse=${encodeURIComponent(t)}`;try{const a=await(await fetch(i)).json();if(!a.success)throw new Error(a.message||"Тариф не найден");const o={box:this.toNumber(a.base_price),pallet:this.toNumber(a.pallet_price),boxCoef:this.toNumber(a.box_coef),perLiter:this.toNumber(a.per_liter)},n=(s=this.tariffs[e])==null?void 0:s[t];return n&&(n.box=o.box,n.pallet=o.pallet),o}catch(r){throw r}}processTariffsData(e){const t={},i={},s=[],r=new Set;let a=!1;for(const[n,f]of Object.entries(e)){t[n]||(t[n]={});for(const[d,l]of Object.entries(f||{})){const c=this.normalizeMarketplace(l.marketplace),p={box:this.toNumber(l.box_price),pallet:this.toNumber(l.pallet_price),marketplace:c,marketplaceId:l.marketplace_id??null};t[n][d]=p;const h=c||this.UNASSIGNED_MARKETPLACE;i[h]||(i[h]={}),i[h][n]||(i[h][n]={}),i[h][n][d]=p,c?r.has(c)||(r.add(c),s.push(c)):a=!0}}const o=[{value:this.ALL_MARKETPLACE,label:"Все маркетплейсы"}];s.forEach(n=>{o.push({value:n,label:n})}),a&&o.push({value:this.UNASSIGNED_MARKETPLACE,label:"Без маркетплейса"}),this.tariffs=t,this.marketplaceTariffs=i,this.marketplaceOptions=o}getTariffsByMarketplace(e){return e===this.ALL_MARKETPLACE?this.tariffs:this.marketplaceTariffs[e]||{}}renderTariffs(){const e=Object.keys(this.tariffs).length>0;this.renderMarketplaceFilter(e);const t=this.getTariffsByMarketplace(this.currentMarketplace),i=Object.keys(t);if(!i.length){this.currentCity="",this.renderCityTabs(t,i),this.renderTariffsTable(t,"");return}(!this.currentCity||!t[this.currentCity])&&(this.currentCity=i[0]),this.renderCityTabs(t,i),this.renderTariffsTable(t,this.currentCity)}renderMarketplaceFilter(e){const{marketplaceSelect:t}=this.elements;if(!t)return;if(!e){t.innerHTML='<option value="">Нет тарифов</option>',t.value="",t.disabled=!0;return}t.disabled=!1,t.innerHTML=this.marketplaceOptions.map(r=>`<option value="${r.value}">${r.label}</option>`).join("");const i=this.marketplaceOptions.find(r=>r.value===this.currentMarketplace),s=i?i.value:this.ALL_MARKETPLACE;this.currentMarketplace=s,t.value=s}handleMarketplaceChange(e){const t=e||this.ALL_MARKETPLACE;t!==this.currentMarketplace&&(this.currentMarketplace=t,this.renderTariffs())}renderCityTabs(e,t){const{cityTabs:i}=this.elements;if(!i||(i.innerHTML="",i.classList.toggle("is-hidden",t.length===0),!t.length))return;const s=document.createDocumentFragment();t.forEach(r=>{const a=document.createElement("button");a.type="button",a.className=`city-tab${r===this.currentCity?" active":""}`,a.dataset.city=r,a.textContent=r,a.addEventListener("click",()=>{this.currentCity!==r&&(this.currentCity=r,this.renderTariffs())}),s.appendChild(a)}),i.appendChild(s)}renderTariffsTable(e,t){const{tableContainer:i}=this.elements;if(!i)return;if(i.classList.remove("is-empty"),i.innerHTML="",!Object.keys(this.tariffs).length){i.classList.add("is-empty"),i.innerHTML=this.createEmptyState({icon:"truck-ramp-box",title:"Нет доступных тарифов",description:"Сейчас в системе нет тарифов. Попробуйте обновить страницу позже."});return}if(!t){i.classList.add("is-empty"),i.innerHTML=this.createEmptyState({icon:"circle-info",title:"Нет данных",description:"Для выбранного маркетплейса нет городов с тарифами."});return}const s=e[t]||{},r=Object.keys(s);if(!r.length){i.classList.add("is-empty"),i.innerHTML=this.createEmptyState({icon:"city",title:"Нет тарифов по выбранному городу",description:"Выберите другой город или маркетплейс, чтобы увидеть доступные склады."});return}const a=r.map(o=>{const n=s[o],f=this.formatPrice(n.box),d=this.formatPrice(n.pallet),l=60*40*40/1e6,c=typeof n.box=="number"&&n.box>0?`≈${this.formatPrice(Math.round(n.box/l))}`:"—",p=typeof n.box=="number"&&n.box>0?'<div class="price-note text-muted">за м³</div>':'<div class="price-note text-muted">нет данных</div>';return`
                <tr>
                    <td>
                        <div class="warehouse-name">${o}</div>
                        <div class="warehouse-location text-muted">Московская область</div>
                    </td>
                    <td>
                        <span class="price-value">${f}</span>
                        <div class="price-note text-muted">за стандартную коробку</div>
                    </td>
                    <td>
                        <span class="price-value">${d}</span>
                        <div class="price-note text-muted">за паллету</div>
                    </td>
                    <td>
                        <span class="price-value">${c}</span>
                        ${p}
                    </td>
                </tr>
            `}).join("");i.innerHTML=`
            <table class="tariffs-table tariffs-table--compact">
                <thead>
                    <tr>
                        <th>Склад назначения</th>
                        <th>Стоимость за коробку</th>
                        <th>Стоимость за паллету</th>
                        <th>Объём (примерный)</th>
                    </tr>
                </thead>
                <tbody>
                    ${a}
                </tbody>
            </table>
            ${this.buildTariffsNote()}
        `,this.ensureTableStyles()}buildTariffsNote(){return`
            <div class="tariffs-note">
                <h4>Дополнительная информация</h4>
                <ul>
                    <li>Стандартная коробка: 60×40×40 см</li>
                    <li>Максимальный вес коробки: 15 кг</li>
                    <li>Паллета: до 220 см высота, до 600 кг</li>
                    <li>Цены указаны без учета дополнительных услуг</li>
                    <li>Нестандартные размеры рассчитываются индивидуально</li>
                </ul>
            </div>
        `}ensureTableStyles(){if(document.getElementById("tariffsTableStyles"))return;const e=document.createElement("style");e.id="tariffsTableStyles",e.textContent=`
            .warehouse-name {
                font-weight: 600;
                color: var(--text-primary);
            }
            .warehouse-location {
                font-size: 0.8rem;
                margin-top: 2px;
            }
            .price-note {
                font-size: 0.8rem;
                margin-top: 2px;
            }
            .tariffs-note {
                margin-top: 24px;
                padding: 20px;
                background: var(--bg-secondary);
                border-radius: var(--radius);
            }
            .tariffs-note h4 {
                font-size: 1rem;
                font-weight: 600;
                margin-bottom: 12px;
                color: var(--text-primary);
            }
            .tariffs-note ul {
                list-style: none;
                padding: 0;
                margin: 0;
            }
            .tariffs-note li {
                padding: 6px 0;
                color: var(--text-secondary);
                font-size: 0.9rem;
                position: relative;
                padding-left: 20px;
            }
            .tariffs-note li::before {
                content: "•";
                color: var(--primary);
                position: absolute;
                left: 0;
                font-weight: bold;
            }
        `,document.head.appendChild(e)}createEmptyState({icon:e="circle-info",iconClass:t="",title:i="",description:s=""}={}){const r=e?`<div class="tariffs-empty-icon"><i class="fas fa-${e} ${t}"></i></div>`:"",a=i?`<div class="tariffs-empty-title">${i}</div>`:"",o=s?`<p class="tariffs-empty-description">${s}</p>`:"";return`
            <div class="tariffs-empty">
                ${r}
                ${a}
                ${o}
            </div>
        `}showLoadingState(){const{tableContainer:e,cityTabs:t,marketplaceSelect:i}=this.elements;e&&(e.classList.add("is-empty"),e.innerHTML=this.createEmptyState({icon:"spinner",iconClass:"fa-spin",title:"Загрузка тарифов",description:"Пожалуйста, подождите — мы подготавливаем данные."})),i&&(i.disabled=!0,i.innerHTML='<option value="all">Загрузка...</option>'),t&&(t.classList.add("is-hidden"),t.innerHTML="")}showErrorState(e){const{tableContainer:t,cityTabs:i,marketplaceSelect:s}=this.elements;t&&(t.classList.add("is-empty"),t.innerHTML=this.createEmptyState({icon:"triangle-exclamation",title:"Не удалось загрузить тарифы",description:e||"Попробуйте повторить попытку немного позже."})),s&&(s.innerHTML='<option value="">Недоступно</option>',s.value="",s.disabled=!0),i&&(i.classList.add("is-hidden"),i.innerHTML="")}formatPrice(e){var t;return typeof e!="number"||Number.isNaN(e)?"—":(t=window.utils)!=null&&t.formatCurrency?window.utils.formatCurrency(e):`${e.toLocaleString("ru-RU")} ₽`}toNumber(e){if(e==null||e==="")return null;const t=Number(e);return Number.isFinite(t)?t:null}normalizeMarketplace(e){if(typeof e!="string")return null;const t=e.trim();return t.length>0?t:null}getTariff(e,t,i="box"){const s=this.tariffs[e];if(!s)return null;const r=s[t];return r?r[i]??null:null}calculateShippingCost(e,t,i,s="box"){const r=this.getTariff(e,t,s);if(r==null)return null;const a=Number(i);return Number.isFinite(a)?r*a:null}}document.addEventListener("DOMContentLoaded",()=>{window.TariffsManager=new u});
