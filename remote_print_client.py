# botsumatra.py — выбор принтера + печать задач из очереди сайта
# Требуется: pip install requests pywin32
# Windows only

import json
import os
import time
import threading
import tempfile
import subprocess
import tkinter as tk
from tkinter import ttk, messagebox, scrolledtext

import requests
import win32print
import win32con

# ==== НАСТРОЙКИ (оставил как у вас) =========================================
NEXT_URL     = "https://ffideal.ru/bridge/bridge/next.php"  # очередь на сайте
DEFAULT_BRANCH = "khasavyurt"
SUMATRA_PATH = r"C:\Users\ffide\AppData\Local\SumatraPDF\SumatraPDF.exe"
LOGFILE      = "print_client.log"
# Филиалы (код → подпись)
BRANCHES = {
    DEFAULT_BRANCH: {
        "name": "Хасавюрт",
    },
    "makhachkala": {
        "name": "Махачкала",
    },
}
CONFIG_PATH = os.path.join(os.path.dirname(__file__), "remote_print_client_config.json")
# ============================================================================

stop_flag = False
selected_printer = None
selected_branch_code = None


def load_config():
    try:
        with open(CONFIG_PATH, "r", encoding="utf-8") as f:
            data = json.load(f)
            if isinstance(data, dict):
                return data
    except FileNotFoundError:
        pass
    except json.JSONDecodeError:
        log("Не удалось разобрать файл конфигурации, используются настройки по умолчанию.")
    except Exception as e:
        log(f"Ошибка чтения конфигурации: {e}")
    return {}


def save_config(config):
    try:
        with open(CONFIG_PATH, "w", encoding="utf-8") as f:
            json.dump(config, f, ensure_ascii=False, indent=2)
    except Exception as e:
        log(f"Ошибка сохранения конфигурации: {e}")

# ---- Утилиты логирования ----------------------------------------------------
def log(msg):
    ts = time.strftime("%Y-%m-%d %H:%M:%S")
    line = f"{ts}  {msg}"
    print(line)
    try:
        with open(LOGFILE, "a", encoding="utf-8") as f:
            f.write(line + "\n")
    except Exception:
        pass


def get_active_context():
    parts = []
    if selected_branch_code and selected_branch_code in BRANCHES:
        parts.append(BRANCHES[selected_branch_code]["name"])
    elif selected_branch_code:
        parts.append(selected_branch_code)
    if selected_printer:
        parts.append(selected_printer)
    return " / ".join(parts) if parts else "контекст не выбран"


# ---- Печать PDF через Sumatra -----------------------------------------------
def print_pdf_via_sumatra(pdf_path, printer_name):
    cmd = [
        SUMATRA_PATH,
        "-print-to", printer_name,
        "-silent",
        "-exit-on-print",
        pdf_path
    ]
    # Без всплытия консоли
    creation = subprocess.CREATE_NO_WINDOW if hasattr(subprocess, "CREATE_NO_WINDOW") else 0
    subprocess.run(cmd, creationflags=creation, timeout=120, check=True)

# ---- Печать текста «сырым» RAW ----------------------------------------------
def print_raw_text(printer_name, text, encoding="utf-8"):
    hPrinter = win32print.OpenPrinter(printer_name)
    try:
        job = win32print.StartDocPrinter(hPrinter, 1, ("RAW Text", None, "RAW"))
        try:
            win32print.StartPagePrinter(hPrinter)
            win32print.WritePrinter(hPrinter, text.encode(encoding, errors="replace"))
            win32print.EndPagePrinter(hPrinter)
        finally:
            win32print.EndDocPrinter(hPrinter)
    finally:
        win32print.ClosePrinter(hPrinter)

# ---- Загрузка PDF ------------------------------------------------------------
def download_pdf(url) -> str:
    r = requests.get(url, stream=True, timeout=30)
    r.raise_for_status()
    fd, tmp_path = tempfile.mkstemp(prefix="ffideal_", suffix=".pdf")
    os.close(fd)
    with open(tmp_path, "wb") as f:
        for chunk in r.iter_content(1024 * 64):
            if chunk:
                f.write(chunk)
    return tmp_path

# ---- Парсер команд очереди ---------------------------------------------------
def parse_job(message: str):
    """
    Поддерживаем два вида:
      PDF:<url>
      TEXT:<строка>
    Возвращает ('pdf', url) или ('text', текст) либо (None, None).
    """
    if not message:
        return (None, None)
    s = message.strip()
    if s.upper().startswith("PDF:"):
        return ("pdf", s[4:].strip())
    if s.upper().startswith("TEXT:"):
        return ("text", s[5:].strip())
    return (None, None)

# ---- Поток опроса очереди ----------------------------------------------------
def build_queue_url(branch_code: str) -> str:
    code = (branch_code or "").strip() or DEFAULT_BRANCH
    return f"{NEXT_URL}?branch={code}"


def poll_loop(branch_code, ui_log_callback):
    global stop_flag, selected_printer
    sess = requests.Session()
    queue_url = build_queue_url(branch_code)
    ui_log_callback("Опрос очереди запущен…")

    backoff = 1
    while not stop_flag:
        try:
            resp = sess.get(queue_url, timeout=35)
            resp.raise_for_status()
            data = resp.json()
            msg = (data or {}).get("message")
            if not msg:
                time.sleep(1.2)
                backoff = 1
                continue

            text = (msg.get("text") or "")
            ui_log_callback(f"Получена задача: {text[:120]}")

            kind, payload = parse_job(text)
            if kind == "pdf":
                # 1) скачать PDF
                ui_log_callback("Скачиваю PDF…")
                path = download_pdf(payload)
                try:
                    # 2) печать
                    ui_log_callback(f"Печать PDF на «{selected_printer}»…")
                    print_pdf_via_sumatra(path, selected_printer)
                    ui_log_callback("✅ Готово (PDF).")
                    log(f"[{get_active_context()}] Printed PDF: {payload}")
                finally:
                    try:
                        os.remove(path)
                    except Exception:
                        pass

            elif kind == "text":
                ui_log_callback(f"Печать текста на «{selected_printer}»…")
                print_raw_text(selected_printer, payload)
                ui_log_callback("✅ Готово (TEXT).")
                log(f"[{get_active_context()}] Printed TEXT: {payload[:60]}")

            else:
                ui_log_callback("⚠️ Неизвестная команда. Ожидаю PDF:<url> или TEXT:<…>.")

            backoff = 1

        except Exception as e:
            ui_log_callback(f"Ошибка опроса/печати: {e}")
            log(f"[{get_active_context()}] Error: {e}")
            time.sleep(backoff)
            backoff = min(backoff * 2, 30)

    ui_log_callback("Опрос очереди остановлен.")

# =========================== TK UI ============================================
class App(tk.Tk):
    def __init__(self):
        super().__init__()
        self.title("FF IDEAL — удалённая печать")
        # Размер окна будет рассчитан после построения интерфейса

        # Палитра и стили
        self.style = ttk.Style()
        try:
            self.style.theme_use("clam")
        except tk.TclError:
            # Если тема недоступна (редкий случай на старых системах), оставляем текущую
            pass

        self.colors = {
            "background": "#F7FAFC",
            "surface": "#FFFFFF",
            "primary": "#2B6CB0",
            "primary_hover": "#2C5282",
            "secondary": "#4A5568",
            "secondary_hover": "#2D3748",
            "accent": "#38B2AC",
            "text": "#1A202C",
        }

        self.configure(bg=self.colors["background"])

        # Базовые стили
        self.style.configure("TFrame", background=self.colors["background"])
        self.style.configure("Body.TLabel", background=self.colors["background"], foreground=self.colors["text"], font=("Segoe UI", 10))
        self.style.configure("Header.TLabel", background=self.colors["background"], foreground=self.colors["text"], font=("Segoe UI", 11, "bold"))
        self.style.configure("Info.TLabel", background=self.colors["background"], foreground=self.colors["text"], font=("Segoe UI", 9))

        button_padding = (12, 8)
        self.style.configure(
            "Primary.TButton",
            background=self.colors["primary"],
            foreground="#FFFFFF",
            font=("Segoe UI", 10, "bold"),
            padding=button_padding,
            borderwidth=0,
        )
        self.style.map(
            "Primary.TButton",
            background=[("active", self.colors["primary_hover"]), ("pressed", self.colors["primary_hover"])],
            foreground=[("disabled", "#CBD5E0")],
        )

        self.style.configure(
            "Secondary.TButton",
            background=self.colors["secondary"],
            foreground="#FFFFFF",
            font=("Segoe UI", 10),
            padding=button_padding,
            borderwidth=0,
        )
        self.style.map(
            "Secondary.TButton",
            background=[("active", self.colors["secondary_hover"]), ("pressed", self.colors["secondary_hover"])],
            foreground=[("disabled", "#A0AEC0")],
        )

        entry_style = "Custom.TEntry"
        self.style.configure(
            entry_style,
            foreground=self.colors["text"],
            fieldbackground=self.colors["surface"],
            bordercolor="#CBD5E0",
            lightcolor="#CBD5E0",
            darkcolor="#CBD5E0",
            padding=6,
        )
        self.style.map(
            entry_style,
            bordercolor=[("focus", self.colors["accent"]), ("!focus", "#CBD5E0")],
            lightcolor=[("focus", self.colors["accent"]), ("!focus", "#CBD5E0")],
            darkcolor=[("focus", self.colors["accent"]), ("!focus", "#CBD5E0")],
            fieldbackground=[("disabled", "#E2E8F0"), ("!disabled", self.colors["surface"])],
        )

        readonly_entry_style = "Readonly.Custom.TEntry"
        self.style.configure(
            readonly_entry_style,
            foreground=self.colors["text"],
            fieldbackground=self.colors["surface"],
            bordercolor="#CBD5E0",
            lightcolor="#CBD5E0",
            darkcolor="#CBD5E0",
            padding=6,
        )
        self.style.map(
            readonly_entry_style,
            bordercolor=[("focus", self.colors["accent"]), ("!focus", "#CBD5E0")],
            lightcolor=[("focus", self.colors["accent"]), ("!focus", "#CBD5E0")],
            darkcolor=[("focus", self.colors["accent"]), ("!focus", "#CBD5E0")],
            fieldbackground=[("readonly", self.colors["surface"]), ("disabled", "#E2E8F0")],
        )

        combobox_style = "Custom.TCombobox"
        self.style.configure(
            combobox_style,
            foreground=self.colors["text"],
            fieldbackground=self.colors["surface"],
            background=self.colors["surface"],
            arrowsize=18,
        )
        self.style.map(
            combobox_style,
            fieldbackground=[("readonly", self.colors["surface"]), ("disabled", "#E2E8F0")],
            foreground=[("disabled", "#A0AEC0"), ("!disabled", self.colors["text"])],
        )

        # Цвета выпадающих списков
        self.option_add("*TCombobox*Listbox.background", self.colors["surface"])
        self.option_add("*TCombobox*Listbox.foreground", self.colors["text"])
        self.option_add("*TCombobox*Listbox.selectBackground", self.colors["primary"])
        self.option_add("*TCombobox*Listbox.selectForeground", "#FFFFFF")

        self.config_data = load_config()

        self.grid_rowconfigure(0, weight=1)
        self.grid_columnconfigure(0, weight=1)

        main_frame = ttk.Frame(self, padding=20, style="TFrame")
        main_frame.grid(row=0, column=0)

        main_frame.columnconfigure(0, weight=1)

        # Филиалы
        selection_frame = ttk.Frame(main_frame, style="TFrame")
        selection_frame.grid(row=0, column=0, sticky="ew")
        selection_frame.columnconfigure(1, weight=1)

        ttk.Label(selection_frame, text="Филиал:", style="Header.TLabel").grid(
            row=0, column=0, sticky="w", pady=(0, 4)
        )
        self.branch_order = [DEFAULT_BRANCH] + [
            code for code in BRANCHES.keys() if code != DEFAULT_BRANCH
        ]
        branch_values = [BRANCHES[code]["name"] for code in self.branch_order]
        self.branch_combo = ttk.Combobox(
            selection_frame,
            values=branch_values,
            state="readonly",
            style=combobox_style,
        )
        initial_branch_code = DEFAULT_BRANCH
        saved_branch = self.config_data.get("branch") if isinstance(self.config_data, dict) else None
        if saved_branch in BRANCHES:
            initial_branch_code = saved_branch
        if initial_branch_code:
            self.branch_combo.set(BRANCHES[initial_branch_code]["name"])
        self.branch_combo.grid(row=0, column=1, sticky="ew", padx=(12, 0), pady=(0, 4))
        self.branch_combo.bind("<<ComboboxSelected>>", self.on_branch_change)

        # Принтеры
        ttk.Label(selection_frame, text="Принтер:", style="Header.TLabel").grid(
            row=1, column=0, sticky="w"
        )
        printers = win32print.EnumPrinters(
            win32print.PRINTER_ENUM_LOCAL | win32print.PRINTER_ENUM_CONNECTIONS
        )
        printer_names = [p[2] for p in printers]
        default_prn = win32print.GetDefaultPrinter()
        if default_prn and default_prn not in printer_names:
            printer_names.insert(0, default_prn)

        self.printer_combo = ttk.Combobox(
            selection_frame,
            values=printer_names,
            state="readonly",
            style=combobox_style,
        )
        saved_printer = None
        if isinstance(self.config_data, dict):
            saved_printer = self.config_data.get("printer")
        if saved_printer and saved_printer in printer_names:
            self.printer_combo.set(saved_printer)
        elif default_prn:
            self.printer_combo.set(default_prn)
        elif printer_names:
            self.printer_combo.set(printer_names[0])
        self.printer_combo.grid(row=1, column=1, sticky="ew", padx=(12, 0), pady=(0, 8))
        self.printer_combo.bind("<<ComboboxSelected>>", self.on_printer_change)

        # URL очереди (только для информации)
        frame_url = ttk.Frame(main_frame, padding=0, style="TFrame")
        frame_url.grid(row=1, column=0, sticky="ew", pady=(12, 0))
        frame_url.columnconfigure(1, weight=1)
        ttk.Label(frame_url, text="URL очереди:", style="Info.TLabel").pack(side="left")
        initial_url = build_queue_url(initial_branch_code or DEFAULT_BRANCH)
        self.url_var = tk.StringVar(value=initial_url)
        ttk.Entry(frame_url, textvariable=self.url_var, state="readonly", style=readonly_entry_style).pack(
            side="left", fill=tk.X, expand=True, padx=(8, 0)
        )

        # Кнопки управления
        btn_frame = ttk.Frame(main_frame, style="TFrame")
        btn_frame.grid(row=2, column=0, sticky="ew", pady=(16, 0))
        btn_frame.columnconfigure(0, weight=1)
        btn_frame.columnconfigure(1, weight=1)

        self.btn_start = ttk.Button(
            btn_frame,
            text="Запустить связку",
            style="Primary.TButton",
            command=self.start_bridge,
        )
        self.btn_start.grid(row=0, column=0, sticky="ew", padx=(0, 8))

        self.btn_stop = ttk.Button(
            btn_frame,
            text="Остановить",
            style="Secondary.TButton",
            state=tk.DISABLED,
            command=self.stop_bridge,
        )
        self.btn_stop.grid(row=0, column=1, sticky="ew")

        # Журнал событий
        self.style.configure(
            "Log.TFrame",
            background=self.colors["surface"],
            bordercolor="#CBD5E0",
            lightcolor="#CBD5E0",
            darkcolor="#CBD5E0",
            borderwidth=1,
        )

        log_container = ttk.Frame(main_frame, style="Log.TFrame", padding=1)
        log_container.grid(row=3, column=0, sticky="nsew", pady=(16, 0))
        log_container.columnconfigure(0, weight=1)
        log_container.rowconfigure(0, weight=1)
        main_frame.rowconfigure(3, weight=1)

        self.log_box = scrolledtext.ScrolledText(
            log_container,
            height=8,
            wrap="word",
            state="disabled",
            relief="flat",
            borderwidth=0,
        )
        self.log_box.grid(row=0, column=0, sticky="nsew")
        self.log_box.configure(
            bg=self.colors["surface"],
            fg=self.colors["text"],
            font=("Segoe UI", 9),
            insertbackground=self.colors["text"],
            highlightthickness=0,
            padx=8,
            pady=8,
        )

        self.update_idletasks()
        self.minsize(self.winfo_reqwidth(), self.winfo_reqheight())
        self.resizable(False, False)

        self.poll_thread = None

        # Сохраним актуальные настройки, если указаны
        self.save_current_config()

    def ui_log(self, text):
        self.log_box.configure(state="normal")
        self.log_box.insert("end", text + "\n")
        self.log_box.see("end")
        self.log_box.configure(state="disabled")
        self.update_idletasks()

    def start_bridge(self):
        global selected_printer, stop_flag, selected_branch_code
        prn = self.printer_combo.get().strip()
        if not prn:
            messagebox.showwarning("Нет принтера", "Выберите принтер.")
            return

        branch_code = self.get_selected_branch_code()
        if not branch_code:
            messagebox.showwarning("Нет филиала", "Выберите филиал.")
            return

        queue_url = build_queue_url(branch_code)

        # Проверим наличие Sumatra
        if not os.path.isfile(SUMATRA_PATH):
            messagebox.showerror("SumatraPDF не найдена",
                                 f"Путь к SumatraPDF.exe неверный:\n{SUMATRA_PATH}")
            return

        selected_printer = prn
        selected_branch_code = branch_code
        self.url_var.set(queue_url)
        stop_flag = False
        self.btn_start.config(state=tk.DISABLED)
        self.btn_stop.config(state=tk.NORMAL)
        branch_name = BRANCHES[branch_code]["name"]
        self.ui_log(f"Связка запущена. Филиал: {branch_name}. Принтер: {selected_printer}")
        self.ui_log("Ожидаю задания…")

        self.save_current_config()

        self.poll_thread = threading.Thread(
            target=poll_loop,
            args=(branch_code, self.ui_log),
            daemon=True,
        )
        self.poll_thread.start()

    def stop_bridge(self):
        global stop_flag
        stop_flag = True
        self.btn_stop.config(state=tk.DISABLED)
        self.btn_start.config(state=tk.NORMAL)
        self.ui_log("Остановка…")

    def on_close(self):
        self.stop_bridge()
        self.destroy()

    def get_selected_branch_code(self):
        name = self.branch_combo.get().strip()
        for code, info in BRANCHES.items():
            if info["name"] == name:
                return code
        return None

    def on_branch_change(self, event=None):
        branch_code = self.get_selected_branch_code()
        if branch_code and branch_code in BRANCHES:
            self.url_var.set(build_queue_url(branch_code))
        else:
            self.url_var.set(build_queue_url(DEFAULT_BRANCH))
        self.save_current_config()

    def on_printer_change(self, event=None):
        self.save_current_config()

    def save_current_config(self):
        branch_code = self.get_selected_branch_code()
        printer_name = self.printer_combo.get().strip()
        config = {
            "branch": branch_code,
            "printer": printer_name if printer_name else None,
        }
        save_config(config)

def main():
    app = App()
    app.protocol("WM_DELETE_WINDOW", app.on_close)
    app.mainloop()

if __name__ == "__main__":
    main()
