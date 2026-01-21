@echo off
REM Автоматическая проверка статусов оплаты Точка Банк
REM Этот скрипт нужно запускать каждые 10 минут через Планировщик заданий Windows

REM Путь к PHP (измените на свой путь к php.exe)
set PHP_PATH=C:\php\php.exe

REM Путь к скрипту синхронизации
set SCRIPT_PATH=%~dp0cron_sync_payments.php

REM Запуск проверки
"%PHP_PATH%" "%SCRIPT_PATH%"

REM Логирование времени последней проверки
echo Проверка выполнена: %date% %time% >> "%~dp0..\logs\auto_check.log"
