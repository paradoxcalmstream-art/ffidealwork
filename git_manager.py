"""
Git Manager — простое управление Git репозиторием
Запуск: python git_manager.py
"""

import subprocess
import os
import tkinter as tk
from tkinter import ttk, messagebox, simpledialog, scrolledtext
from datetime import datetime

class GitManager:
    def __init__(self):
        self.root = tk.Tk()
        self.root.title("Git Manager — FFideal")
        self.root.geometry("700x600")
        self.root.configure(bg="#1e1e1e")

        # Путь к репозиторию (папка где лежит этот скрипт)
        self.repo_path = os.path.dirname(os.path.abspath(__file__))

        self.setup_ui()
        self.refresh_status()

    def setup_ui(self):
        # Стили
        style = ttk.Style()
        style.theme_use('clam')
        style.configure("TButton", padding=10, font=('Segoe UI', 10))
        style.configure("Green.TButton", background="#28a745")
        style.configure("Blue.TButton", background="#007bff")
        style.configure("Orange.TButton", background="#fd7e14")
        style.configure("Red.TButton", background="#dc3545")

        # === Заголовок ===
        header = tk.Frame(self.root, bg="#2d2d2d", pady=10)
        header.pack(fill="x")

        tk.Label(
            header,
            text="🚀 Git Manager",
            font=('Segoe UI', 18, 'bold'),
            bg="#2d2d2d",
            fg="white"
        ).pack()

        # === Текущая ветка ===
        self.branch_frame = tk.Frame(self.root, bg="#1e1e1e", pady=10)
        self.branch_frame.pack(fill="x", padx=20)

        tk.Label(
            self.branch_frame,
            text="Текущая ветка:",
            font=('Segoe UI', 10),
            bg="#1e1e1e",
            fg="#888"
        ).pack(side="left")

        self.branch_label = tk.Label(
            self.branch_frame,
            text="загрузка...",
            font=('Segoe UI', 12, 'bold'),
            bg="#1e1e1e",
            fg="#4fc3f7"
        )
        self.branch_label.pack(side="left", padx=10)

        # === Основные кнопки ===
        main_frame = tk.Frame(self.root, bg="#1e1e1e", pady=10)
        main_frame.pack(fill="x", padx=20)

        tk.Label(
            main_frame,
            text="📥 Получить / 📤 Отправить",
            font=('Segoe UI', 11, 'bold'),
            bg="#1e1e1e",
            fg="white"
        ).pack(anchor="w", pady=(0, 10))

        btn_row1 = tk.Frame(main_frame, bg="#1e1e1e")
        btn_row1.pack(fill="x", pady=5)

        tk.Button(
            btn_row1,
            text="⬇️ PULL\nСкачать изменения",
            command=self.git_pull,
            bg="#28a745",
            fg="white",
            font=('Segoe UI', 10, 'bold'),
            width=20,
            height=3
        ).pack(side="left", padx=5)

        tk.Button(
            btn_row1,
            text="⬆️ PUSH\nОтправить изменения",
            command=self.git_push,
            bg="#007bff",
            fg="white",
            font=('Segoe UI', 10, 'bold'),
            width=20,
            height=3
        ).pack(side="left", padx=5)

        tk.Button(
            btn_row1,
            text="🔄 SYNC\nPull + Push",
            command=self.git_sync,
            bg="#6f42c1",
            fg="white",
            font=('Segoe UI', 10, 'bold'),
            width=20,
            height=3
        ).pack(side="left", padx=5)

        # === Коммит ===
        commit_frame = tk.Frame(self.root, bg="#1e1e1e", pady=10)
        commit_frame.pack(fill="x", padx=20)

        tk.Label(
            commit_frame,
            text="💾 Сохранить изменения (Commit)",
            font=('Segoe UI', 11, 'bold'),
            bg="#1e1e1e",
            fg="white"
        ).pack(anchor="w", pady=(0, 10))

        commit_row = tk.Frame(commit_frame, bg="#1e1e1e")
        commit_row.pack(fill="x", pady=5)

        tk.Label(
            commit_row,
            text="Сообщение:",
            bg="#1e1e1e",
            fg="#888",
            font=('Segoe UI', 10)
        ).pack(side="left")

        self.commit_entry = tk.Entry(
            commit_row,
            font=('Segoe UI', 10),
            width=40,
            bg="#3c3c3c",
            fg="white",
            insertbackground="white"
        )
        self.commit_entry.pack(side="left", padx=10)
        self.commit_entry.insert(0, "Обновление кода")

        tk.Button(
            commit_row,
            text="✅ COMMIT",
            command=self.git_commit,
            bg="#fd7e14",
            fg="white",
            font=('Segoe UI', 10, 'bold'),
            width=12
        ).pack(side="left", padx=5)

        # === Ветки ===
        branch_section = tk.Frame(self.root, bg="#1e1e1e", pady=10)
        branch_section.pack(fill="x", padx=20)

        tk.Label(
            branch_section,
            text="🌿 Управление ветками",
            font=('Segoe UI', 11, 'bold'),
            bg="#1e1e1e",
            fg="white"
        ).pack(anchor="w", pady=(0, 10))

        branch_btns = tk.Frame(branch_section, bg="#1e1e1e")
        branch_btns.pack(fill="x", pady=5)

        tk.Button(
            branch_btns,
            text="📋 Список веток",
            command=self.show_branches,
            bg="#17a2b8",
            fg="white",
            font=('Segoe UI', 9),
            width=15
        ).pack(side="left", padx=5)

        tk.Button(
            branch_btns,
            text="➕ Новая ветка",
            command=self.create_branch,
            bg="#28a745",
            fg="white",
            font=('Segoe UI', 9),
            width=15
        ).pack(side="left", padx=5)

        tk.Button(
            branch_btns,
            text="🔀 Сменить ветку",
            command=self.switch_branch,
            bg="#ffc107",
            fg="black",
            font=('Segoe UI', 9),
            width=15
        ).pack(side="left", padx=5)

        tk.Button(
            branch_btns,
            text="🔗 Merge в dev",
            command=self.merge_to_dev,
            bg="#6f42c1",
            fg="white",
            font=('Segoe UI', 9),
            width=15
        ).pack(side="left", padx=5)

        # === Быстрые команды ===
        quick_frame = tk.Frame(self.root, bg="#1e1e1e", pady=10)
        quick_frame.pack(fill="x", padx=20)

        tk.Label(
            quick_frame,
            text="⚡ Быстрые команды",
            font=('Segoe UI', 11, 'bold'),
            bg="#1e1e1e",
            fg="white"
        ).pack(anchor="w", pady=(0, 10))

        quick_btns = tk.Frame(quick_frame, bg="#1e1e1e")
        quick_btns.pack(fill="x", pady=5)

        tk.Button(
            quick_btns,
            text="📊 Статус",
            command=self.git_status,
            bg="#6c757d",
            fg="white",
            font=('Segoe UI', 9),
            width=12
        ).pack(side="left", padx=5)

        tk.Button(
            quick_btns,
            text="📜 История",
            command=self.git_log,
            bg="#6c757d",
            fg="white",
            font=('Segoe UI', 9),
            width=12
        ).pack(side="left", padx=5)

        tk.Button(
            quick_btns,
            text="🔍 Diff",
            command=self.git_diff,
            bg="#6c757d",
            fg="white",
            font=('Segoe UI', 9),
            width=12
        ).pack(side="left", padx=5)

        tk.Button(
            quick_btns,
            text="🔄 Обновить",
            command=self.refresh_status,
            bg="#20c997",
            fg="white",
            font=('Segoe UI', 9),
            width=12
        ).pack(side="left", padx=5)

        # === Лог вывода ===
        log_frame = tk.Frame(self.root, bg="#1e1e1e", pady=10)
        log_frame.pack(fill="both", expand=True, padx=20, pady=(0, 20))

        tk.Label(
            log_frame,
            text="📋 Вывод команд:",
            font=('Segoe UI', 10),
            bg="#1e1e1e",
            fg="#888"
        ).pack(anchor="w")

        self.log_text = scrolledtext.ScrolledText(
            log_frame,
            font=('Consolas', 9),
            bg="#0d0d0d",
            fg="#00ff00",
            height=10,
            wrap=tk.WORD
        )
        self.log_text.pack(fill="both", expand=True, pady=5)

    def run_git(self, *args):
        """Выполняет git команду и возвращает результат"""
        try:
            result = subprocess.run(
                ['git'] + list(args),
                cwd=self.repo_path,
                capture_output=True,
                text=True,
                encoding='utf-8',
                errors='replace'
            )
            output = result.stdout + result.stderr
            return result.returncode == 0, output.strip()
        except Exception as e:
            return False, str(e)

    def log(self, message, tag="info"):
        """Добавляет сообщение в лог"""
        timestamp = datetime.now().strftime("%H:%M:%S")
        self.log_text.insert(tk.END, f"[{timestamp}] {message}\n")
        self.log_text.see(tk.END)

    def refresh_status(self):
        """Обновляет информацию о текущей ветке"""
        success, branch = self.run_git('branch', '--show-current')
        if success and branch:
            self.branch_label.config(text=branch)
        else:
            self.branch_label.config(text="не определена")

    def git_pull(self):
        """Скачать изменения с сервера"""
        self.log("⬇️ Выполняю git pull...")
        success, output = self.run_git('pull')
        self.log(output)
        if success:
            messagebox.showinfo("Pull", "✅ Изменения успешно скачаны!")
        else:
            messagebox.showerror("Ошибка", f"❌ Ошибка при pull:\n{output}")
        self.refresh_status()

    def git_push(self):
        """Отправить изменения на сервер"""
        self.log("⬆️ Выполняю git push...")
        success, output = self.run_git('push')
        self.log(output)
        if success:
            messagebox.showinfo("Push", "✅ Изменения отправлены!")
        else:
            messagebox.showerror("Ошибка", f"❌ Ошибка при push:\n{output}")

    def git_sync(self):
        """Pull + Push"""
        self.git_pull()
        self.git_push()

    def git_commit(self):
        """Закоммитить все изменения"""
        message = self.commit_entry.get().strip()
        if not message:
            messagebox.showwarning("Внимание", "Введите сообщение коммита!")
            return

        # Добавляем все файлы
        self.log("📁 Добавляю файлы (git add -A)...")
        self.run_git('add', '-A')

        # Коммитим
        self.log(f"💾 Коммичу: {message}")
        success, output = self.run_git('commit', '-m', message)
        self.log(output)

        if success:
            messagebox.showinfo("Commit", "✅ Изменения сохранены!")
            self.commit_entry.delete(0, tk.END)
            self.commit_entry.insert(0, "Обновление кода")
        elif "nothing to commit" in output:
            messagebox.showinfo("Commit", "ℹ️ Нет изменений для сохранения")
        else:
            messagebox.showerror("Ошибка", f"❌ Ошибка:\n{output}")

    def git_status(self):
        """Показать статус"""
        self.log("📊 Git status:")
        success, output = self.run_git('status', '-s')
        if output:
            self.log(output)
        else:
            self.log("Нет изменений")

    def git_log(self):
        """Показать историю коммитов"""
        self.log("📜 Последние коммиты:")
        success, output = self.run_git('log', '--oneline', '-10')
        self.log(output)

    def git_diff(self):
        """Показать изменения"""
        self.log("🔍 Изменённые файлы:")
        success, output = self.run_git('diff', '--stat')
        if output:
            self.log(output)
        else:
            self.log("Нет изменений")

    def show_branches(self):
        """Показать список веток"""
        self.log("🌿 Список веток:")
        success, output = self.run_git('branch', '-a')
        self.log(output)

    def create_branch(self):
        """Создать новую ветку"""
        name = simpledialog.askstring(
            "Новая ветка",
            "Введите название ветки:\n(например: feature/new-design)",
            parent=self.root
        )
        if name:
            name = name.strip().replace(' ', '-')
            self.log(f"➕ Создаю ветку: {name}")
            success, output = self.run_git('checkout', '-b', name)
            self.log(output)
            if success:
                messagebox.showinfo("Ветка", f"✅ Ветка '{name}' создана!")
            else:
                messagebox.showerror("Ошибка", f"❌ Ошибка:\n{output}")
            self.refresh_status()

    def switch_branch(self):
        """Переключиться на другую ветку"""
        # Получаем список веток
        success, output = self.run_git('branch')
        if not success:
            messagebox.showerror("Ошибка", "Не удалось получить список веток")
            return

        branches = [b.strip().replace('* ', '') for b in output.split('\n') if b.strip()]

        if not branches:
            messagebox.showinfo("Ветки", "Нет доступных веток")
            return

        # Диалог выбора
        dialog = tk.Toplevel(self.root)
        dialog.title("Выберите ветку")
        dialog.geometry("300x200")
        dialog.configure(bg="#2d2d2d")

        tk.Label(
            dialog,
            text="Выберите ветку:",
            bg="#2d2d2d",
            fg="white",
            font=('Segoe UI', 10)
        ).pack(pady=10)

        listbox = tk.Listbox(
            dialog,
            font=('Segoe UI', 10),
            bg="#3c3c3c",
            fg="white",
            selectbackground="#007bff"
        )
        listbox.pack(fill="both", expand=True, padx=20, pady=5)

        for branch in branches:
            listbox.insert(tk.END, branch)

        def on_select():
            selection = listbox.curselection()
            if selection:
                branch = listbox.get(selection[0])
                dialog.destroy()
                self.log(f"🔀 Переключаюсь на: {branch}")
                success, output = self.run_git('checkout', branch)
                self.log(output)
                if success:
                    messagebox.showinfo("Ветка", f"✅ Переключено на '{branch}'")
                else:
                    messagebox.showerror("Ошибка", f"❌ Ошибка:\n{output}")
                self.refresh_status()

        tk.Button(
            dialog,
            text="Переключить",
            command=on_select,
            bg="#007bff",
            fg="white",
            font=('Segoe UI', 10)
        ).pack(pady=10)

    def merge_to_dev(self):
        """Смержить текущую ветку в dev"""
        success, current = self.run_git('branch', '--show-current')

        if current == 'dev':
            messagebox.showinfo("Merge", "Вы уже на ветке dev")
            return

        if current == 'main':
            messagebox.showwarning("Внимание", "Нельзя мержить main в dev!")
            return

        confirm = messagebox.askyesno(
            "Подтверждение",
            f"Смержить '{current}' в 'dev'?\n\n"
            f"Будет выполнено:\n"
            f"1. git checkout dev\n"
            f"2. git merge {current}"
        )

        if confirm:
            self.log(f"🔗 Мержу {current} → dev")

            # Переключаемся на dev
            success, output = self.run_git('checkout', 'dev')
            self.log(output)

            if not success:
                messagebox.showerror("Ошибка", "Не удалось переключиться на dev")
                return

            # Мержим
            success, output = self.run_git('merge', current)
            self.log(output)

            if success:
                messagebox.showinfo("Merge", f"✅ '{current}' успешно смержена в dev!")
            else:
                messagebox.showerror("Ошибка", f"❌ Конфликт при merge:\n{output}")

            self.refresh_status()

    def run(self):
        self.root.mainloop()


if __name__ == "__main__":
    app = GitManager()
    app.run()
