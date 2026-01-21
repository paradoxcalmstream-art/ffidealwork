<?php
if (!function_exists('ff_render_email_template')) {
    /**
     * Возвращает HTML-шаблон письма с фирменным оформлением и кнопкой.
     *
     * @param string      $title      Заголовок письма (отображается в шапке).
     * @param string[]    $lines      Текстовые абзацы письма.
     * @param string|null $buttonUrl  Ссылка для кнопки (абсолютный URL).
     * @param string|null $buttonText Текст кнопки.
     * @param string|null $footer     Дополнительный текст мелким шрифтом.
     */
    function ff_render_email_template(
        string $title,
        array $lines,
        ?string $buttonUrl = null,
        ?string $buttonText = null,
        ?string $footer = null
    ): string {
        $safeTitle = htmlspecialchars($title, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        $paragraphs = '';
        foreach ($lines as $line) {
            $paragraphs .= '<p style="margin:0 0 16px 0;font-size:16px;line-height:1.5;color:#1a1a1a;">'
                . nl2br(htmlspecialchars($line, ENT_QUOTES | ENT_HTML5, 'UTF-8'))
                . '</p>';
        }

        $buttonHtml = '';
        if (!empty($buttonUrl) && !empty($buttonText)) {
            $buttonHtml = '<p style="text-align:center;margin:32px 0;">'
                . '<a href="' . htmlspecialchars($buttonUrl, ENT_QUOTES | ENT_HTML5, 'UTF-8') . '" '
                . 'style="display:inline-block;padding:14px 28px;background:#ff6b00;color:#ffffff;text-decoration:none;'
                . 'font-weight:600;border-radius:6px;font-size:16px;">'
                . htmlspecialchars($buttonText, ENT_QUOTES | ENT_HTML5, 'UTF-8')
                . '</a></p>';
        }

        $footerHtml = '';
        if (!empty($footer)) {
            $footerHtml = '<p style="margin:24px 0 0 0;font-size:13px;line-height:1.4;color:#6b7280;">'
                . nl2br(htmlspecialchars($footer, ENT_QUOTES | ENT_HTML5, 'UTF-8'))
                . '</p>';
        }

        return '<!DOCTYPE html>'
            . '<html lang="ru">'
            . '<head>'
            . '<meta charset="UTF-8">'
            . '<title>' . $safeTitle . '</title>'
            . '</head>'
            . '<body style="margin:0;padding:0;background:#f5f7fb;font-family:\'Segoe UI\',Roboto,Helvetica,Arial,sans-serif;">'
            . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" '
            . 'style="padding:24px 0;">'
            . '<tr><td align="center">'
            . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" '
            . 'style="max-width:600px;background:#ffffff;border-radius:12px;overflow:hidden;box-shadow:0 10px 30px rgba(15,23,42,0.08);">'
            . '<tr><td style="background:#0f172a;padding:24px 32px;text-align:center;">'
            . '<div style="color:#ffffff;font-size:18px;letter-spacing:0.4px;text-transform:uppercase;">FFIDEAL.RU</div>'
            . '<div style="margin-top:8px;font-size:22px;font-weight:700;color:#ffffff;">'
            . '<strong>' . $safeTitle . '</strong>'
            . '</div>'
            . '</td></tr>'
            . '<tr><td style="padding:32px 32px 24px 32px;">'
            . $paragraphs
            . $buttonHtml
            . $footerHtml
            . '</td></tr>'
            . '<tr><td style="background:#f8fafc;padding:16px 32px;text-align:center;font-size:12px;color:#94a3b8;">'
            . 'Письмо отправлено автоматически, пожалуйста, не отвечайте на него.'
            . '</td></tr>'
            . '</table>'
            . '</td></tr>'
            . '</table>'
            . '</body>'
            . '</html>';
    }
}

if (!function_exists('ff_render_password_reset_email')) {
    /**
     * Specialized template for password reset email with highlighted code.
     * Code is displayed in large font in a separate block for better readability.
     *
     * @param string $resetCode 6-digit reset code
     * @param string $email User email (for link in email if needed)
     * @return string HTML email
     */
    function ff_render_password_reset_email(string $resetCode, string $email): string {
        $scheme = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ? 'https' : 'http';
        if (!empty($_SERVER['HTTP_X_FORWARDED_PROTO'])) {
            $forwardedProto = strtolower((string) $_SERVER['HTTP_X_FORWARDED_PROTO']);
            if (strpos($forwardedProto, ',') !== false) {
                $forwardedProto = trim(explode(',', $forwardedProto)[0]);
            }
            if (in_array($forwardedProto, ['https', 'http'], true)) {
                $scheme = $forwardedProto;
            }
        }
        $host = $_SERVER['HTTP_HOST'] ?? ($_SERVER['SERVER_NAME'] ?? 'localhost');
        $link = $scheme . '://' . $host . '/forgot_password.php?email=' . urlencode($email);
        
        $safeCode = htmlspecialchars($resetCode, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        
        return '<!DOCTYPE html>'
            . '<html lang="ru">'
            . '<head>'
            . '<meta charset="UTF-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1.0">'
            . '<title>Восстановление пароля — FFIDEAL.RU</title>'
            . '</head>'
            . '<body style="margin:0;padding:0;background:#f5f7fb;font-family:\'Segoe UI\',Roboto,Helvetica,Arial,sans-serif;">'
            . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="padding:24px 0;">'
            . '<tr><td align="center">'
            . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:600px;background:#ffffff;border-radius:12px;overflow:hidden;box-shadow:0 10px 30px rgba(15,23,42,0.08);">'
            
            // Header
            . '<tr><td style="background:#0f172a;padding:24px 32px;text-align:center;">'
            . '<div style="color:#ffffff;font-size:18px;letter-spacing:0.4px;text-transform:uppercase;">FFIDEAL.RU</div>'
            . '<div style="margin-top:8px;font-size:22px;font-weight:700;color:#ffffff;">Восстановление пароля</div>'
            . '</td></tr>'
            
            // Content
            . '<tr><td style="padding:32px 32px 24px 32px;">'
            
            // Intro text
            . '<p style="margin:0 0 24px 0;font-size:16px;line-height:1.6;color:#1a1a1a;">'
            . 'Мы получили запрос на восстановление доступа к вашему аккаунту FFIDEAL.RU.'
            . '</p>'
            
            // Code display - HIGHLIGHTED BLOCK
            . '<div style="background:#f8fafc;border:2px solid #e2e8f0;border-radius:12px;padding:32px;text-align:center;margin:32px 0;">'
            . '<p style="margin:0 0 12px 0;font-size:14px;font-weight:600;color:#64748b;text-transform:uppercase;letter-spacing:0.5px;">Ваш код восстановления</p>'
            . '<div style="font-size:48px;font-weight:700;letter-spacing:8px;color:#0f172a;font-family:\'Courier New\',monospace;margin:16px 0;word-break:break-all;">'
            . $safeCode
            . '</div>'
            . '<p style="margin:12px 0 0 0;font-size:13px;color:#94a3b8;">Код действителен 15 минут</p>'
            . '</div>'
            
            // Instructions
            . '<p style="margin:24px 0 0 0;font-size:16px;line-height:1.6;color:#1a1a1a;">'
            . 'Введите этот код на странице восстановления пароля и задайте новый пароль.'
            . '</p>'
            
            // Link to page (as text, not button)
            . '<p style="margin:24px 0 0 0;font-size:15px;line-height:1.6;color:#64748b;">'
            . 'Если вы уже на странице восстановления, просто введите код выше.'
            . '</p>'
            
            // Footer
            . '<p style="margin:32px 0 0 0;font-size:13px;line-height:1.4;color:#6b7280;border-top:1px solid #e2e8f0;padding-top:24px;">'
            . 'Если вы не запрашивали восстановление пароля, проигнорируйте это сообщение или свяжитесь с нашей поддержкой.'
            . '</p>'
            
            . '</td></tr>'
            
            // Bottom footer
            . '<tr><td style="background:#f8fafc;padding:16px 32px;text-align:center;font-size:12px;color:#94a3b8;">'
            . 'Письмо отправлено автоматически, пожалуйста, не отвечайте на него.'
            . '</td></tr>'
            
            . '</table>'
            . '</td></tr>'
            . '</table>'
            . '</body>'
            . '</html>';
    }
}

if (!function_exists('ff_render_login_code_email')) {
    /**
     * Specialized template for login code email with highlighted code.
     * Code is displayed in large font in a separate block for better readability.
     *
     * @param string $loginCode 6-digit login code
     * @return string HTML email
     */
    function ff_render_login_code_email(string $loginCode): string {
        $safeCode = htmlspecialchars($loginCode, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        
        return '<!DOCTYPE html>'
            . '<html lang="ru">'
            . '<head>'
            . '<meta charset="UTF-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1.0">'
            . '<title>Код для входа — FFIDEAL.RU</title>'
            . '</head>'
            . '<body style="margin:0;padding:0;background:#f5f7fb;font-family:\'Segoe UI\',Roboto,Helvetica,Arial,sans-serif;">'
            . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="padding:24px 0;">'
            . '<tr><td align="center">'
            . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:600px;background:#ffffff;border-radius:12px;overflow:hidden;box-shadow:0 10px 30px rgba(15,23,42,0.08);">'
            
            // Header
            . '<tr><td style="background:#0f172a;padding:24px 32px;text-align:center;">'
            . '<div style="color:#ffffff;font-size:18px;letter-spacing:0.4px;text-transform:uppercase;">FFIDEAL.RU</div>'
            . '<div style="margin-top:8px;font-size:22px;font-weight:700;color:#ffffff;">Код для входа в систему</div>'
            . '</td></tr>'
            
            // Content
            . '<tr><td style="padding:32px 32px 24px 32px;">'
            
            // Intro text
            . '<p style="margin:0 0 24px 0;font-size:16px;line-height:1.6;color:#1a1a1a;">'
            . 'Здравствуйте!'
            . '</p>'
            
            // Code display - HIGHLIGHTED BLOCK
            . '<div style="background:#f8fafc;border:2px solid #e2e8f0;border-radius:12px;padding:32px;text-align:center;margin:32px 0;">'
            . '<p style="margin:0 0 12px 0;font-size:14px;font-weight:600;color:#64748b;text-transform:uppercase;letter-spacing:0.5px;">Ваш код для входа</p>'
            . '<div style="font-size:48px;font-weight:700;letter-spacing:8px;color:#0f172a;font-family:\'Courier New\',monospace;margin:16px 0;word-break:break-all;">'
            . $safeCode
            . '</div>'
            . '<p style="margin:12px 0 0 0;font-size:13px;color:#94a3b8;">Код действителен 10 минут</p>'
            . '</div>'
            
            // Instructions
            . '<p style="margin:24px 0 0 0;font-size:16px;line-height:1.6;color:#1a1a1a;">'
            . 'Введите этот код на странице входа для авторизации в системе.'
            . '</p>'
            
            // Link to page (as text, not button)
            . '<p style="margin:24px 0 0 0;font-size:15px;line-height:1.6;color:#64748b;">'
            . 'Если вы уже на странице входа, просто введите код выше.'
            . '</p>'
            
            // Footer
            . '<p style="margin:32px 0 0 0;font-size:13px;line-height:1.4;color:#6b7280;border-top:1px solid #e2e8f0;padding-top:24px;">'
            . 'Если вы не запрашивали код для входа, проигнорируйте это сообщение или свяжитесь с нашей поддержкой.'
            . '</p>'
            
            . '</td></tr>'
            
            // Bottom footer
            . '<tr><td style="background:#f8fafc;padding:16px 32px;text-align:center;font-size:12px;color:#94a3b8;">'
            . 'Письмо отправлено автоматически, пожалуйста, не отвечайте на него.'
            . '</td></tr>'
            
            . '</table>'
            . '</td></tr>'
            . '</table>'
            . '</body>'
            . '</html>';
    }
}
