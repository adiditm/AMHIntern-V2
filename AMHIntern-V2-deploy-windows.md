# Panduan Setup Akses Deploy Server AMHIntern-V2 (Windows 10/11)

Panduan ini berisi langkah lengkap untuk menyiapkan akses **FTP (Production & Trial)** dan **SSH + Database (via server)** untuk repository `AMHIntern-V2` di laptop **Windows 10 / Windows 11** menggunakan PowerShell dan MCP Antigravity.

> **Penting — Keamanan Kredensial:** File ini tidak menyimpan password apa pun. Siapkan password FTP dan SSH dari file `~/.gemini/config/mcp_config.json` di mesin sumber Anda, lalu isi ke placeholder `<ISI_PASSWORD_FTP>` dan `<ISI_PASSWORD_SSH>`. **Jangan pernah commit** folder `.gemini\config\` atau `server\config.secret.php` ke Git.

---

## Ringkasan Target Server

| Layanan | Host | Port | User | Root / Keterangan |
|---|---|---|---|---|
| **FTP Production** | `amhtechno.com` | `21` | `amhtechno-ftp-533@amhtechno.com` | `/public_html/intern.amhtechno.com` |
| **FTP Trial** | `amhtechno.com` | `21` | `amhtechno-ftp-533@amhtechno.com` | `/public_html/trial.amhtechno.com` |
| **SSH Server** | `amhtechno.com` | `4522` | `root` | Akses shell & query MySQL lokal (`amhtechn_intern` / `amhtechn_intrial`) |

---

## Prasyarat di Windows

Buka **PowerShell** dan pastikan Git serta Python 3.11+ sudah terpasang:

```powershell
# 1. Install Git & Python jika belum ada
winget install Git.Git
winget install Python.Python.3.12

# Tutup lalu buka ulang PowerShell setelah instalasi, lalu verifikasi:
git --version
python --version

# 2. Install paramiko (wajib di Windows karena modul Unix `pty` tidak tersedia di Windows)
python -m pip install --upgrade pip paramiko
```

Catat lokasi `python.exe` untuk dipakai di `mcp_config.json` (opsional, atau cukup pakai `python` jika sudah masuk PATH):

```powershell
(Get-Command python).Source
```

---

## Langkah 1: Clone Repository & Siapkan Folder Config

```powershell
# Contoh clone ke C:\Projects\AMHIntern-V2 (sesuaikan dengan folder pilihan Anda)
mkdir C:\Projects -Force
cd C:\Projects
git clone https://github.com/adiditm/AMHIntern-V2.git
cd C:\Projects\AMHIntern-V2
git checkout security/hardening-php56
```

> **Catatan `server\config.secret.php`:** File `server/config.secret.php` di-ignore oleh Git. Jika Anda membutuhkan file tersebut secara lokal (misalnya untuk referensi lokal), salin manual dari mesin sumber atau download dari server Production via FTP setelah Langkah 2 selesai.

Buat folder config Antigravity di Windows:

```powershell
mkdir "$env:USERPROFILE\.gemini\config" -Force
```

---

## Langkah 2: Buat Script MCP FTP (`ftp_amhintern_mcp.py`)

Script berikut sudah disesuaikan untuk Windows: menggunakan `posixpath` untuk seluruh path FTP di server Linux dan mengonversi separator backslash (`\`) menjadi slash (`/`), serta membaca password dari environment variable `FTP_PASS` tanpa hardcode password di dalam script.

Simpan kode berikut ke `%USERPROFILE%\.gemini\config\ftp_amhintern_mcp.py` (misalnya lewat `notepad "$env:USERPROFILE\.gemini\config\ftp_amhintern_mcp.py"`):

```python
#!/usr/bin/env python3
"""
FTP MCP Server & CLI for AMHIntern (Windows & Cross-Platform)
Communicates via JSON-RPC over stdio for MCP clients, or directly via CLI.
"""

import ftplib
import json
import os
import posixpath
import sys
import traceback

DEFAULT_HOST = "amhtechno.com"
DEFAULT_PORT = 21
DEFAULT_USER = "amhtechno-ftp-533@amhtechno.com"
DEFAULT_REMOTE_ROOT = "/public_html/intern.amhtechno.com"


def get_config():
    passwd = os.environ.get("FTP_PASS", "")
    if not passwd:
        raise ValueError("Environment variable FTP_PASS belum diset.")
    local_root = os.environ.get("LOCAL_ROOT") or os.getcwd()
    return {
        "host": os.environ.get("FTP_HOST", DEFAULT_HOST),
        "port": int(os.environ.get("FTP_PORT", DEFAULT_PORT)),
        "user": os.environ.get("FTP_USER", DEFAULT_USER),
        "passwd": passwd,
        "remote_root": os.environ.get("FTP_REMOTE_ROOT", DEFAULT_REMOTE_ROOT).rstrip("/"),
        "local_root": os.path.abspath(local_root).rstrip("\\/"),
    }


def get_ftp(cfg=None):
    if cfg is None:
        cfg = get_config()
    ftp = ftplib.FTP(timeout=20)
    ftp.connect(cfg["host"], cfg["port"])
    ftp.login(cfg["user"], cfg["passwd"])
    ftp.set_pasv(True)
    return ftp


def to_posix(path):
    return path.replace("\\", "/")


def resolve_remote_path(path, cfg):
    path = to_posix(path.strip()) if path else ""
    if not path or path == ".":
        return cfg["remote_root"]
    if path.startswith("/"):
        return path
    return f"{cfg['remote_root']}/{path.lstrip('/')}"


def resolve_local_path(path, cfg):
    path = path.strip() if path else ""
    if os.path.isabs(path):
        return os.path.abspath(path)
    return os.path.abspath(os.path.join(cfg["local_root"], path))


def ensure_remote_dir(ftp, remote_dir):
    parts = [p for p in to_posix(remote_dir).split("/") if p]
    current = ""
    for part in parts:
        current += "/" + part
        try:
            ftp.cwd(current)
        except ftplib.error_perm:
            try:
                ftp.mkd(current)
            except ftplib.error_perm:
                pass


TOOLS = [
    {
        "name": "ftp_list_files",
        "description": "List files and directories in AMHIntern FTP server.",
        "inputSchema": {
            "type": "object",
            "properties": {
                "path": {
                    "type": "string",
                    "description": "Remote directory path (e.g. 'masterdata', 'framework', or empty for root)",
                }
            },
        },
    },
    {
        "name": "ftp_read_file",
        "description": "Read content of a text file from AMHIntern FTP server.",
        "inputSchema": {
            "type": "object",
            "properties": {
                "remote_path": {
                    "type": "string",
                    "description": "Remote file path (e.g. 'memstock/withdraw.php')",
                }
            },
            "required": ["remote_path"],
        },
    },
    {
        "name": "ftp_upload_file",
        "description": "Upload a file from local AMHIntern project to FTP server.",
        "inputSchema": {
            "type": "object",
            "properties": {
                "local_path": {
                    "type": "string",
                    "description": "Local file path (e.g. 'memstock/withdraw.php' or absolute path)",
                },
                "remote_path": {
                    "type": "string",
                    "description": "Target remote path. Defaults to same relative path as local_path.",
                },
            },
            "required": ["local_path"],
        },
    },
    {
        "name": "ftp_download_file",
        "description": "Download a file from FTP server to local project directory.",
        "inputSchema": {
            "type": "object",
            "properties": {
                "remote_path": {
                    "type": "string",
                    "description": "Remote file path (e.g. 'memstock/withdraw.php')",
                },
                "local_path": {
                    "type": "string",
                    "description": "Target local path. Defaults to same relative path in LOCAL_ROOT.",
                },
            },
            "required": ["remote_path"],
        },
    },
]


def handle_call_tool(name, args):
    cfg = get_config()
    ftp = get_ftp(cfg)
    try:
        if name == "ftp_list_files":
            target_path = resolve_remote_path(args.get("path", ""), cfg)
            ftp.cwd(target_path)
            lines = []
            ftp.dir(lines.append)
            return f"Remote Path: {ftp.pwd()}\n\n" + "\n".join(lines)

        elif name == "ftp_read_file":
            target_path = resolve_remote_path(args["remote_path"], cfg)
            lines = []
            ftp.retrlines(f"RETR {target_path}", lines.append)
            return "\n".join(lines)

        elif name == "ftp_upload_file":
            local_full = resolve_local_path(args["local_path"], cfg)
            if not os.path.exists(local_full):
                raise FileNotFoundError(f"Local file not found: {local_full}")

            remote_input = args.get("remote_path") or ""
            if not remote_input:
                try:
                    rel = os.path.relpath(local_full, cfg["local_root"])
                except ValueError:
                    rel = os.path.basename(local_full)
                if rel.startswith(".."):
                    rel = os.path.basename(local_full)
                remote_full = resolve_remote_path(to_posix(rel), cfg)
            else:
                remote_full = resolve_remote_path(remote_input, cfg)

            remote_dir = posixpath.dirname(remote_full)
            ensure_remote_dir(ftp, remote_dir)

            file_size = os.path.getsize(local_full)
            with open(local_full, "rb") as f:
                ftp.storbinary(f"STOR {remote_full}", f)

            return f"Successfully uploaded {local_full} ({file_size} bytes) -> {remote_full}"

        elif name == "ftp_download_file":
            remote_full = resolve_remote_path(args["remote_path"], cfg)
            local_input = args.get("local_path") or ""
            if not local_input:
                if remote_full.startswith(cfg["remote_root"]):
                    rel = posixpath.relpath(remote_full, cfg["remote_root"])
                else:
                    rel = posixpath.basename(remote_full)
                local_full = resolve_local_path(rel.replace("/", os.sep), cfg)
            else:
                local_full = resolve_local_path(local_input, cfg)

            parent_dir = os.path.dirname(local_full)
            if parent_dir:
                os.makedirs(parent_dir, exist_ok=True)
            with open(local_full, "wb") as f:
                ftp.retrbinary(f"RETR {remote_full}", f.write)

            size = os.path.getsize(local_full)
            return f"Successfully downloaded {remote_full} ({size} bytes) -> {local_full}"

        else:
            raise ValueError(f"Unknown tool: {name}")
    finally:
        try:
            ftp.quit()
        except Exception:
            pass


def run_mcp_loop():
    while True:
        line = sys.stdin.readline()
        if not line:
            break
        line = line.strip()
        if not line:
            continue
        try:
            req = json.loads(line)
        except Exception:
            continue

        method = req.get("method")
        msg_id = req.get("id")

        if method == "initialize":
            res = {
                "jsonrpc": "2.0",
                "id": msg_id,
                "result": {
                    "protocolVersion": "2024-11-05",
                    "capabilities": {"tools": {}},
                    "serverInfo": {"name": "ftp-amhintern-prod", "version": "1.0.0"},
                },
            }
            sys.stdout.write(json.dumps(res) + "\n")
            sys.stdout.flush()
        elif method == "notifications/initialized":
            pass
        elif method == "tools/list":
            res = {"jsonrpc": "2.0", "id": msg_id, "result": {"tools": TOOLS}}
            sys.stdout.write(json.dumps(res) + "\n")
            sys.stdout.flush()
        elif method == "tools/call":
            params = req.get("params", {})
            tool_name = params.get("name")
            tool_args = params.get("arguments", {})
            try:
                text_out = handle_call_tool(tool_name, tool_args)
                res = {
                    "jsonrpc": "2.0",
                    "id": msg_id,
                    "result": {"content": [{"type": "text", "text": text_out}]},
                }
            except Exception as e:
                res = {
                    "jsonrpc": "2.0",
                    "id": msg_id,
                    "result": {
                        "isError": True,
                        "content": [{"type": "text", "text": f"FTP Error: {str(e)}\n{traceback.format_exc()}"}],
                    },
                }
            sys.stdout.write(json.dumps(res) + "\n")
            sys.stdout.flush()
        elif method == "ping":
            res = {"jsonrpc": "2.0", "id": msg_id, "result": {}}
            sys.stdout.write(json.dumps(res) + "\n")
            sys.stdout.flush()


def main():
    if len(sys.argv) > 1:
        cmd = sys.argv[1].lower()
        if cmd == "list":
            target = sys.argv[2] if len(sys.argv) > 2 else ""
            print(handle_call_tool("ftp_list_files", {"path": target}))
        elif cmd == "upload":
            if len(sys.argv) < 3:
                print("Usage: python ftp_amhintern_mcp.py upload <local_path> [remote_path]")
                sys.exit(1)
            lp = sys.argv[2]
            rp = sys.argv[3] if len(sys.argv) > 3 else ""
            print(handle_call_tool("ftp_upload_file", {"local_path": lp, "remote_path": rp}))
        elif cmd == "download":
            if len(sys.argv) < 3:
                print("Usage: python ftp_amhintern_mcp.py download <remote_path> [local_path]")
                sys.exit(1)
            rp = sys.argv[2]
            lp = sys.argv[3] if len(sys.argv) > 3 else ""
            print(handle_call_tool("ftp_download_file", {"remote_path": rp, "local_path": lp}))
        elif cmd == "read":
            if len(sys.argv) < 3:
                print("Usage: python ftp_amhintern_mcp.py read <remote_path>")
                sys.exit(1)
            rp = sys.argv[2]
            print(handle_call_tool("ftp_read_file", {"remote_path": rp}))
        else:
            print(f"Unknown command: {cmd}")
            print("Supported commands: list, upload, download, read")
            sys.exit(1)
    else:
        run_mcp_loop()


if __name__ == "__main__":
    main()
```

---

## Langkah 3: Buat Script MCP SSH (`ssh_amhtechno_mcp.py`)

Di Windows, modul standar Python `pty` tidak tersedia, jadi script SSH ini menggunakan `paramiko` (sudah di-install di langkah Prasyarat). Mendukung autentikasi SSH key maupun `SSH_PASS` dari environment variable.

Simpan kode berikut ke `%USERPROFILE%\.gemini\config\ssh_amhtechno_mcp.py`:

```python
#!/usr/bin/env python3
"""
SSH MCP Server & CLI for amhtechno.com (Windows compatible via paramiko)
Communicates via JSON-RPC over stdio for MCP clients, or directly via CLI.
"""

import json
import os
import sys
import traceback
import paramiko

DEFAULT_HOST = "amhtechno.com"
DEFAULT_PORT = 4522
DEFAULT_USER = "root"


def get_config():
    return {
        "host": os.environ.get("SSH_HOST", DEFAULT_HOST),
        "port": int(os.environ.get("SSH_PORT", DEFAULT_PORT)),
        "user": os.environ.get("SSH_USER", DEFAULT_USER),
        "passwd": os.environ.get("SSH_PASS", ""),
    }


def run_ssh(command, timeout=30, cfg=None):
    if cfg is None:
        cfg = get_config()

    client = paramiko.SSHClient()
    client.set_missing_host_key_policy(paramiko.AutoAddPolicy())
    try:
        client.connect(
            hostname=cfg["host"],
            port=cfg["port"],
            username=cfg["user"],
            password=cfg["passwd"] or None,
            timeout=10,
            look_for_keys=True,
            allow_agent=True,
        )
        _, stdout, stderr = client.exec_command(command, timeout=timeout)
        out = stdout.read().decode("utf-8", errors="replace")
        err = stderr.read().decode("utf-8", errors="replace")
        exit_code = stdout.channel.recv_exit_status()
        combined = out + (("\n" + err) if err else "")
        return exit_code, combined.replace("\r\n", "\n")
    finally:
        client.close()


TOOLS = [
    {
        "name": "ssh_exec",
        "description": "Execute a shell command on amhtechno.com via SSH as root.",
        "inputSchema": {
            "type": "object",
            "properties": {
                "command": {"type": "string", "description": "Shell command to execute remotely"},
                "timeout": {"type": "integer", "description": "Timeout in seconds (default 30)"},
            },
            "required": ["command"],
        },
    },
    {
        "name": "ssh_server_status",
        "description": "Check uptime, load, memory, disk, PHP/Apache processes, and MySQL processlist on amhtechno.com.",
        "inputSchema": {"type": "object", "properties": {}},
    },
]


def handle_call_tool(name, args):
    cfg = get_config()
    if name == "ssh_exec":
        cmd = args["command"]
        timeout = int(args.get("timeout", 30))
        code, out = run_ssh(cmd, timeout=timeout, cfg=cfg)
        return f"[exit_code={code}]\n{out}"
    elif name == "ssh_server_status":
        cmd = (
            "uptime; free -m; df -h / /home; "
            "ps aux | grep -E 'php|httpd|mysqld' | grep -v grep | head -n 40; "
            "mysql -e 'SHOW PROCESSLIST;' 2>&1 | head -n 40"
        )
        code, out = run_ssh(cmd, timeout=20, cfg=cfg)
        return f"[exit_code={code}]\n{out}"
    else:
        raise ValueError(f"Unknown tool: {name}")


def run_mcp_loop():
    while True:
        line = sys.stdin.readline()
        if not line:
            break
        line = line.strip()
        if not line:
            continue
        try:
            req = json.loads(line)
        except Exception:
            continue

        method = req.get("method")
        msg_id = req.get("id")

        if method == "initialize":
            res = {
                "jsonrpc": "2.0",
                "id": msg_id,
                "result": {
                    "protocolVersion": "2024-11-05",
                    "capabilities": {"tools": {}},
                    "serverInfo": {"name": "ssh-amhtechno-root", "version": "1.0.0"},
                },
            }
            sys.stdout.write(json.dumps(res) + "\n")
            sys.stdout.flush()
        elif method == "notifications/initialized":
            pass
        elif method == "tools/list":
            res = {"jsonrpc": "2.0", "id": msg_id, "result": {"tools": TOOLS}}
            sys.stdout.write(json.dumps(res) + "\n")
            sys.stdout.flush()
        elif method == "tools/call":
            params = req.get("params", {})
            tool_name = params.get("name")
            tool_args = params.get("arguments", {})
            try:
                text_out = handle_call_tool(tool_name, tool_args)
                res = {
                    "jsonrpc": "2.0",
                    "id": msg_id,
                    "result": {"content": [{"type": "text", "text": text_out}]},
                }
            except Exception as e:
                res = {
                    "jsonrpc": "2.0",
                    "id": msg_id,
                    "result": {
                        "isError": True,
                        "content": [{"type": "text", "text": f"SSH Error: {str(e)}\n{traceback.format_exc()}"}],
                    },
                }
            sys.stdout.write(json.dumps(res) + "\n")
            sys.stdout.flush()
        elif method == "ping":
            res = {"jsonrpc": "2.0", "id": msg_id, "result": {}}
            sys.stdout.write(json.dumps(res) + "\n")
            sys.stdout.flush()


def main():
    if len(sys.argv) > 1:
        cmd = sys.argv[1].lower()
        if cmd == "exec":
            if len(sys.argv) < 3:
                print("Usage: python ssh_amhtechno_mcp.py exec <command>")
                sys.exit(1)
            print(handle_call_tool("ssh_exec", {"command": sys.argv[2]}))
        elif cmd == "status":
            print(handle_call_tool("ssh_server_status", {}))
        else:
            print(f"Unknown command: {cmd}")
            print("Supported commands: exec, status")
            sys.exit(1)
    else:
        run_mcp_loop()


if __name__ == "__main__":
    main()
```

---

## Langkah 4: Konfigurasi `%USERPROFILE%\.gemini\config\mcp_config.json`

Buka atau buat `%USERPROFILE%\.gemini\config\mcp_config.json`. Jika file sudah ada dan berisi server MCP lain, cukup gabungkan 3 entri di bawah ke dalam object `"mcpServers"`.

Ganti:
- `<USERNAME>` dengan nama user Windows Anda (`echo $env:USERNAME`)
- `C:\\Projects\\AMHIntern-V2` dengan lokasi folder repo Anda (gunakan `\\` ganda di JSON)
- `<ISI_PASSWORD_FTP>` dan `<ISI_PASSWORD_SSH>` dengan password asli dari mesin sumber Anda

> **Penting:** Salin nilai `FTP_PASS` **sama persis karakter demi karakter** dari `~/.gemini/config/mcp_config.json` sumber (termasuk spasi di akhir jika memang ada).

```json
{
  "mcpServers": {
    "ftp-amhintern-prod": {
      "command": "python",
      "args": [
        "C:\\Users\\<USERNAME>\\.gemini\\config\\ftp_amhintern_mcp.py"
      ],
      "env": {
        "FTP_HOST": "amhtechno.com",
        "FTP_PORT": "21",
        "FTP_USER": "amhtechno-ftp-533@amhtechno.com",
        "FTP_PASS": "<ISI_PASSWORD_FTP>",
        "FTP_REMOTE_ROOT": "/public_html/intern.amhtechno.com",
        "LOCAL_ROOT": "C:\\Projects\\AMHIntern-V2"
      }
    },
    "ftp-amhintern-trial": {
      "command": "python",
      "args": [
        "C:\\Users\\<USERNAME>\\.gemini\\config\\ftp_amhintern_mcp.py"
      ],
      "env": {
        "FTP_HOST": "amhtechno.com",
        "FTP_PORT": "21",
        "FTP_USER": "amhtechno-ftp-533@amhtechno.com",
        "FTP_PASS": "<ISI_PASSWORD_FTP>",
        "FTP_REMOTE_ROOT": "/public_html/trial.amhtechno.com",
        "LOCAL_ROOT": "C:\\Projects\\AMHIntern-V2"
      }
    },
    "ssh-amhtechno-root": {
      "command": "python",
      "args": [
        "C:\\Users\\<USERNAME>\\.gemini\\config\\ssh_amhtechno_mcp.py"
      ],
      "env": {
        "SSH_HOST": "amhtechno.com",
        "SSH_PORT": "4522",
        "SSH_USER": "root",
        "SSH_PASS": "<ISI_PASSWORD_SSH>"
      }
    }
  }
}
```

> Jika Antigravity tidak menemukan `python` di PATH, ganti `"command": "python"` dengan path penuh `python.exe`, misalnya `"C:\\Users\\<USERNAME>\\AppData\\Local\\Programs\\Python\\Python312\\python.exe"`. Setelah mengedit `mcp_config.json`, restart Antigravity agar daftar MCP server ter-load ulang.

---

## Langkah 5: Verifikasi Koneksi di PowerShell

Untuk mengetes langsung dari PowerShell (set env var sementara hanya untuk sesi terminal saat ini):

```powershell
cd C:\Projects\AMHIntern-V2

$env:FTP_PASS = "<ISI_PASSWORD_FTP>"
$env:FTP_REMOTE_ROOT = "/public_html/intern.amhtechno.com"
$env:LOCAL_ROOT = "C:\Projects\AMHIntern-V2"

# 1. Test FTP list root Production
python "$env:USERPROFILE\.gemini\config\ftp_amhintern_mcp.py" list

# 2. Contoh download & upload satu file (test jika perlu)
# python "$env:USERPROFILE\.gemini\config\ftp_amhintern_mcp.py" download memstock/withdraw.php
# python "$env:USERPROFILE\.gemini\config\ftp_amhintern_mcp.py" upload memstock/withdraw.php memstock/withdraw.php

# 3. Test SSH status server
$env:SSH_PASS = "<ISI_PASSWORD_SSH>"
python "$env:USERPROFILE\.gemini\config\ssh_amhtechno_mcp.py" status

# 4. Test query MySQL read-only via SSH (menggunakan server/config.secret.php di server)
python "$env:USERPROFILE\.gemini\config\ssh_amhtechno_mcp.py" exec "php -r 'include \"/home/amhtechno/public_html/intern.amhtechno.com/server/config.secret.php\"; \$m=new mysqli(\"localhost\",\"amhtechn_intern\",DB_PASS_INTERN,\"amhtechn_intern\"); echo json_encode(\$m->query(\"SELECT VERSION() v, NOW() n\")->fetch_assoc()).\"\n\";'"
```

Untuk menargetkan **Trial** lewat CLI, ubah `$env:FTP_REMOTE_ROOT = "/public_html/trial.amhtechno.com"`.

---

## Langkah 6: Hardening Opsional (Disarankan)

1. **Gunakan SSH Key Authentication** agar tidak perlu bergantung pada `SSH_PASS`:
   ```powershell
   ssh-keygen -t ed25519 -C "windows-laptop-amhintern"
   type "$env:USERPROFILE\.ssh\id_ed25519.pub" | ssh -p 4522 root@amhtechno.com "mkdir -p ~/.ssh && chmod 700 ~/.ssh && cat >> ~/.ssh/authorized_keys && chmod 600 ~/.ssh/authorized_keys"
   ```
   Setelah SSH key berjalan, hapus atau kosongkan `SSH_PASS` di `mcp_config.json`.
2. **Jangan pernah commit** file `.gemini\config\mcp_config.json` atau `server\config.secret.php` ke Git maupun cloud sync publik.
3. **Database langsung dari luar (`3306`) memang diblokir** oleh firewall server (`Connection refused`) dan `classes/myrzrbrdg.php` diblokir `403` oleh `.htaccess`. Gunakan jalur **SSH + PHP CLI di server** (contoh di Langkah 5 poin 4).
