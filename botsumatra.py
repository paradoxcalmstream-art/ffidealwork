# botsumatra_full.py
# Python ≥ 3.9  |  pip install pywin32 pyTelegramBotAPI
import os
import threading
import subprocess
import logging
import tkinter as tk
from tkinter import ttk, messagebox
import win32print
import win32con
import telebot

TELEGRAM_TOKEN = "7472477435:AAHRSz3NdObL_Mng7gCNVWsqyFt7Ch23-Zw"
SUMATRA_PATH   = r"C:\Users\ffide\AppData\Local\SumatraPDF\SumatraPDF.exe"
LOGFILE        = "log.txt"

selected_printer     = None
selected_paper_name  = None
selected_orientation = "portrait"   # "portrait" | "landscape"

logging.basicConfig(
    filename=LOGFILE,
    level=logging.INFO,
    format="%(asctime)s [%(levelname)s] %(message)s",
    datefmt="%Y-%m-%d %H:%M:%S"
)

def get_printer_paper_names(printer_name):
    """Вернёт список имён всех форм (format names) выбранного принтера."""
    handle = win32print.OpenPrinter(printer_name)
    try:
        forms = win32print.EnumForms(handle)
        names = []
        for f in forms:
            if "FormName" in f:
                names.append(f["FormName"])
            elif "Name" in f:
                names.append(f["Name"])
        logging.info(f"Форматы «{printer_name}»: {names}")
        return names
    finally:
        win32print.ClosePrinter(handle)

def add_custom_form(printer_name, form_name, width_mm, height_mm):
    W = int(float(width_mm)  * 1000)
    H = int(float(height_mm) * 1000)
    form_info = {
        "Flags": 0,
        "Name":  form_name,
        "Size":  (W, H),
        "ImageableArea": (0, 0, W, H)
    }
    hPrinter = win32print.OpenPrinter(printer_name)
    try:
        existing = get_printer_paper_names(printer_name)
        if form_name in existing:
            win32print.DeleteForm(hPrinter, form_name)
        win32print.AddForm(hPrinter, 1, form_info)
        logging.info(f"Создан новый формат «{form_name}» {width_mm}×{height_mm} мм")
    finally:
        win32print.ClosePrinter(hPrinter)

def set_printer_form_and_orientation(printer_name, form_name,
                                     orientation: str):
    hPrinter = win32print.OpenPrinter(printer_name)
    try:
        props   = win32print.GetPrinter(hPrinter, 2)
        devmode = props["pDevMode"]
        devmode.FormName = form_name
        devmode.Fields  |= win32con.DM_FORMNAME

        if orientation == "landscape":
            devmode.Orientation = 2   # DMORIENT_LANDSCAPE
        else:
            devmode.Orientation = 1   # DMORIENT_PORTRAIT
        devmode.Fields |= win32con.DM_ORIENTATION

        win32print.DocumentProperties(
            None, hPrinter, printer_name,
            devmode, devmode,
            win32con.DM_IN_BUFFER | win32con.DM_OUT_BUFFER
        )
        props["pDevMode"] = devmode
        win32print.SetPrinter(hPrinter, 2, props, 0)
        logging.info(f"Установлен формат «{form_name}», ориентация={orientation}")
    finally:
        win32print.ClosePrinter(hPrinter)

def print_pdf_via_sumatra(pdf_path, printer_name):
    cmd = [
        SUMATRA_PATH,
        "-print-to", printer_name,
        "-silent",
        "-exit-on-print",
        pdf_path
    ]
    subprocess.run(
        cmd,
        creationflags=subprocess.CREATE_NO_WINDOW,
        timeout=60,
        check=True
    )

bot = telebot.TeleBot(TELEGRAM_TOKEN, parse_mode=None)

@bot.message_handler(content_types=["document"])
def handle_pdf(message):
    try:
        fn = message.document.file_name or "doc.pdf"
        if not fn.lower().endswith(".pdf"):
            bot.reply_to(message, "❌ Пришлите PDF‑файл.")
            return
        file_info = bot.get_file(message.document.file_id)
        data      = bot.download_file(file_info.file_path)
        tmp_path  = os.path.join(os.getcwd(), fn)
        with open(tmp_path, "wb") as f:
            f.write(data)

        bot.reply_to(message, "🖨 Печать началась…")
        logging.info(f"Получен файл {fn} от {message.chat.id}")

        # --- Добавлено: если выбран "Как в PDF" — не трогаем формат/ориентацию ---
        if selected_printer and selected_paper_name and selected_paper_name != "Как в PDF":
            set_printer_form_and_orientation(
                selected_printer,
                selected_paper_name,
                selected_orientation
            )
        # -------------------------------------------------------------------------
        print_pdf_via_sumatra(tmp_path, selected_printer)
        bot.send_message(message.chat.id, "✅ Готово.")
    except Exception as e:
        logging.error(f"Ошибка печати: {e}")
        bot.send_message(message.chat.id, f"❌ Ошибка печати: {e}")

def run_bot_forever():
    while True:
        try:
            bot.polling(none_stop=True, interval=1, timeout=20)
        except Exception as e:
            logging.error(f"Сбой бота: {e}; перезапуск через 5 с")
            import time; time.sleep(5)

def refresh_forms(printer):
    """Перечитывает формы выбранного принтера в выпадающий список."""
    forms = get_printer_paper_names(printer)
    forms = ["Как в PDF"] + forms   # В начало списка добавляем пункт!
    size_combo["values"] = forms
    if forms:
        size_combo.set(forms[0])
    else:
        size_combo.set("")

def on_printer_change(event=None):
    prn = printer_combo.get()
    if prn:
        refresh_forms(prn)

def create_new_form():
    prn   = printer_combo.get()
    name  = entry_name.get().strip()
    w     = entry_w.get().replace(",", ".").strip()
    h     = entry_h.get().replace(",", ".").strip()
    if not (prn and name and w and h):
        messagebox.showwarning("Недостаточно данных",
                               "Заполните имя и размеры (мм).")
        return
    try:
        add_custom_form(prn, name, w, h)
        refresh_forms(prn)
        size_combo.set(name)
        messagebox.showinfo("Формат создан",
                            f"Формат «{name}» {w}×{h} мм сохранён.")
    except Exception as e:
        messagebox.showerror("Ошибка создания формата", str(e))

def start_bot():
    global selected_printer, selected_paper_name, selected_orientation
    selected_printer     = printer_combo.get()
    selected_paper_name  = size_combo.get()
    selected_orientation = orient_var.get()

    if not selected_printer:
        messagebox.showwarning("Нет принтера", "Выберите принтер.")
        return
    if not selected_paper_name:
        messagebox.showwarning("Нет формата", "Выберите формат бумаги.")
        return

    btn_start.config(state=tk.DISABLED)
    threading.Thread(target=run_bot_forever, daemon=True).start()
    messagebox.showinfo("Бот запущен",
                        "Telegram‑бот запущен и готов принимать PDF‑файлы.")

root = tk.Tk()
root.title("Telegram‑принтер PDF   |   Форматы + печать")
root.geometry("460x420")
root.resizable(False, False)

tk.Label(root, text="Принтер:").pack(pady=(12, 0))
printers = win32print.EnumPrinters(
    win32print.PRINTER_ENUM_LOCAL | win32print.PRINTER_ENUM_CONNECTIONS
)
printer_names = [p[2] for p in printers]
default_prn   = win32print.GetDefaultPrinter()
if default_prn and default_prn not in printer_names:
    printer_names.insert(0, default_prn)

printer_combo = ttk.Combobox(root, values=printer_names, state="readonly")
if default_prn:
    printer_combo.set(default_prn)
printer_combo.pack(pady=4, fill=tk.X, padx=24)
printer_combo.bind("<<ComboboxSelected>>", on_printer_change)

tk.Label(root, text="Формат бумаги (существующий):").pack(pady=(10, 0))
size_combo = ttk.Combobox(root, values=[], state="readonly")
size_combo.pack(pady=4, fill=tk.X, padx=24)

frame_new = tk.LabelFrame(root, text="Создать новый формат")
frame_new.pack(padx=16, pady=14, fill=tk.X)

tk.Label(frame_new, text="Имя формата:").grid(row=0, column=0, sticky="e", pady=2)
entry_name = tk.Entry(frame_new, width=18)
entry_name.grid(row=0, column=1, pady=2, padx=4)

tk.Label(frame_new, text="Ширина, мм:").grid(row=1, column=0, sticky="e")
entry_w = tk.Entry(frame_new, width=8)
entry_w.grid(row=1, column=1, sticky="w", padx=4)

tk.Label(frame_new, text="Высота, мм:").grid(row=2, column=0, sticky="e")
entry_h = tk.Entry(frame_new, width=8)
entry_h.grid(row=2, column=1, sticky="w", padx=4)

btn_create = tk.Button(frame_new, text="Сохранить формат",
                       command=create_new_form)
btn_create.grid(row=3, column=0, columnspan=2, pady=6)

orient_var = tk.StringVar(value="portrait")
frame_orient = tk.LabelFrame(root, text="Ориентация")
frame_orient.pack(padx=16, pady=8, fill=tk.X)
tk.Radiobutton(frame_orient, text="Книжная", value="portrait",
               variable=orient_var).pack(side="left", padx=10, pady=4)
tk.Radiobutton(frame_orient, text="Альбомная", value="landscape",
               variable=orient_var).pack(side="left", padx=10, pady=4)

btn_start = tk.Button(root, text="Запустить бота", bg="#4CAF50", fg="white",
                      command=start_bot, height=2)
btn_start.pack(pady=20, fill=tk.X, padx=60)

tk.Label(root,
         text="После запуска отправьте PDF‑файл боту для печати.",
         fg="gray").pack(pady=(0, 10))

if default_prn:
    refresh_forms(default_prn)

root.mainloop()
