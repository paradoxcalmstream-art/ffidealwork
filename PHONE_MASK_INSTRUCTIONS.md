# Инструкция по добавлению маски телефона с префиксом +7

## Изменения в receiver.js

### 1. Добавить функцию initPhoneMask после validatePhone (после строки 145)

Вставить следующий код между строками 145 и 147:

```javascript
// Маска ввода телефона с префиксом +7
function initPhoneMask(inputId) {
    const input = document.getElementById(inputId);
    if (!input) return;
    
    // Устанавливаем начальное значение +7
    if (!input.value || input.value.trim() === '') {
        input.value = '+7';
    }
    
    // При фокусе - если поле пустое или не начинается с +7, устанавливаем +7
    input.addEventListener('focus', function() {
        if (!this.value || !this.value.startsWith('+7')) {
            this.value = '+7';
            // Устанавливаем курсор после +7
            setTimeout(() => {
                this.setSelectionRange(2, 2);
            }, 0);
        }
    });
    
    // При вводе - обрабатываем только цифры после +7
    input.addEventListener('input', function(e) {
        let value = this.value;
        
        // Если пользователь пытается удалить +7, восстанавливаем
        if (!value.startsWith('+7')) {
            // Если начинается с 7, заменяем на +7
            if (value.startsWith('7')) {
                value = '+7' + value.substring(1);
            } else if (value.startsWith('8')) {
                // Если начинается с 8, заменяем на +7
                value = '+7' + value.substring(1);
            } else {
                // Иначе добавляем +7 в начало
                value = '+7' + value.replace(/\D/g, '');
            }
        }
        
        // Оставляем только +7 и цифры после него
        const digits = value.replace(/\D/g, '');
        if (digits.startsWith('7')) {
            value = '+7' + digits.substring(1);
        } else if (digits.startsWith('8')) {
            value = '+7' + digits.substring(1);
        } else {
            value = '+7' + digits;
        }
        
        // Ограничиваем до 12 символов (+7 + 10 цифр)
        if (value.length > 12) {
            value = value.substring(0, 12);
        }
        
        // Форматируем: +7 (XXX) XXX-XX-XX
        const digitsOnly = value.replace(/\D/g, '').substring(1); // Убираем +7
        if (digitsOnly.length > 0) {
            let formatted = '+7';
            if (digitsOnly.length > 0) {
                formatted += ' (' + digitsOnly.substring(0, 3);
            }
            if (digitsOnly.length > 3) {
                formatted += ') ' + digitsOnly.substring(3, 6);
            }
            if (digitsOnly.length > 6) {
                formatted += '-' + digitsOnly.substring(6, 8);
            }
            if (digitsOnly.length > 8) {
                formatted += '-' + digitsOnly.substring(8, 10);
            }
            value = formatted;
        }
        
        this.value = value;
        
        // Сохраняем позицию курсора
        const cursorPos = this.selectionStart;
        const oldLength = this.value.length;
        
        // Восстанавливаем позицию курсора с учётом изменений
        setTimeout(() => {
            const newLength = this.value.length;
            const lengthDiff = newLength - oldLength;
            const newCursorPos = Math.min(cursorPos + lengthDiff, this.value.length);
            this.setSelectionRange(newCursorPos, newCursorPos);
        }, 0);
    });
    
    // При вставке - обрабатываем как ввод
    input.addEventListener('paste', function(e) {
        e.preventDefault();
        const pasted = (e.clipboardData || window.clipboardData).getData('text');
        // Оставляем только цифры
        const digits = pasted.replace(/\D/g, '');
        if (digits.length > 0) {
            // Если начинается с 7 или 8, убираем первую цифру
            const phoneDigits = digits.startsWith('7') || digits.startsWith('8') 
                ? digits.substring(1) 
                : digits;
            // Ограничиваем до 10 цифр
            const limitedDigits = phoneDigits.substring(0, 10);
            // Форматируем
            let formatted = '+7';
            if (limitedDigits.length > 0) {
                formatted += ' (' + limitedDigits.substring(0, 3);
            }
            if (limitedDigits.length > 3) {
                formatted += ') ' + limitedDigits.substring(3, 6);
            }
            if (limitedDigits.length > 6) {
                formatted += '-' + limitedDigits.substring(6, 8);
            }
            if (limitedDigits.length > 8) {
                formatted += '-' + limitedDigits.substring(8, 10);
            }
            this.value = formatted;
            // Устанавливаем курсор в конец
            this.setSelectionRange(this.value.length, this.value.length);
        }
    });
    
    // При потере фокуса - если только +7, оставляем как есть (для валидации)
    input.addEventListener('blur', function() {
        if (this.value === '+7' || this.value === '+7 ') {
            // Оставляем +7 для валидации
            this.value = '+7';
        }
    });
}
```

### 2. Изменить поле senderPhone (строка 496)

Заменить:
```html
<input type="tel" class="input-field" id="senderPhone" name="sender" pattern="[0-9]{10,15}" required placeholder="+7 (___) ___-__-__">
```

На:
```html
<input type="tel" class="input-field" id="senderPhone" name="sender" required placeholder="+7 (___) ___-__-__" value="+7">
```

### 3. Изменить поле fbsPhone (строка 1605)

Заменить:
```html
<input type="tel" class="input-field" id="fbsPhone" name="phone" required placeholder="+7 (___) ___-__-__">
```

На:
```html
<input type="tel" class="input-field" id="fbsPhone" name="phone" required placeholder="+7 (___) ___-__-__" value="+7">
```

### 4. Добавить вызов initPhoneMask в initManualReceptionForm (перед закрывающей скобкой на строке 616)

Добавить перед строкой 616:
```javascript
    // Инициализация маски телефона
    initPhoneMask('senderPhone');
```

### 5. Добавить вызов initPhoneMask в initFBSForm (перед закрывающей скобкой на строке 1677)

Добавить перед строкой 1677:
```javascript
    // Инициализация маски телефона
    initPhoneMask('fbsPhone');
```

### 6. Обновить валидацию в handleManualReceptionSubmit (строка 1352)

Заменить:
```javascript
    // Валидация формата телефона
    if (!validatePhone(senderPhone)) {
        showStatus('error', 'Пожалуйста, введите корректный номер телефона (10-11 цифр).');
        return;
    }
```

На:
```javascript
    // Валидация формата телефона
    // Убираем форматирование для проверки (оставляем только цифры)
    const phoneDigits = senderPhone.replace(/\D/g, '');
    if (phoneDigits.length < 11 || phoneDigits.length > 12) {
        showStatus('error', 'Пожалуйста, введите корректный номер телефона (10 цифр после +7).');
        return;
    }
    // Проверяем, что номер начинается с 7 (после +7)
    if (phoneDigits.length === 12 && !phoneDigits.startsWith('7')) {
        showStatus('error', 'Пожалуйста, введите корректный номер телефона.');
        return;
    }
```

### 7. Обновить валидацию в handleFBSSubmit (строка 1792)

Заменить:
```javascript
    // Валидация формата телефона
    if (!validatePhone(phone)) {
        showFBSStatus('error', 'Пожалуйста, введите корректный номер телефона (10-11 цифр).');
        return;
    }
```

На:
```javascript
    // Валидация формата телефона
    // Убираем форматирование для проверки (оставляем только цифры)
    const phoneDigits = phone.replace(/\D/g, '');
    if (phoneDigits.length < 11 || phoneDigits.length > 12) {
        showFBSStatus('error', 'Пожалуйста, введите корректный номер телефона (10 цифр после +7).');
        return;
    }
    // Проверяем, что номер начинается с 7 (после +7)
    if (phoneDigits.length === 12 && !phoneDigits.startsWith('7')) {
        showFBSStatus('error', 'Пожалуйста, введите корректный номер телефона.');
        return;
    }
```
