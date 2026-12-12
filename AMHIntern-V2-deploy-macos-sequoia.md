# Panduan Setup Akses Deploy Server AMHIntern-V2 (macOS Sequoia)

Panduan ini berisi langkah lengkap untuk menyiapkan akses **FTP (Production & Trial)** dan **SSH + Database (via server)** untuk repository `AMHIntern-V2` di **macOS Sequoia** (Apple Silicon maupun Intel) menggunakan `zsh` dan MCP Antigravity.

> **Penting — Keamanan Kredensial:** File ini tidak menyimpan password apa pun. Siapkan password FTP dan SSH dari file `~/.gemini/config/mcp_config.json` di Mac sumber Anda, lalu isi ke placeholder `<ISI_PASSWORD_FTP>` dan `<ISI_PASSWORD_SSH>`. **Jangan pernah commit** `~/.gemini/config/` atau `server/config.secret.php` ke Git.

---

## Ringkasan Target Server

| Layanan | Host | Port | User | Root / Keterangan |
|---|---|---|---|---|
| **FTP Production** | `amhtechno.com` | `21` | `amhtechno-ftp-533@amhtechno.com` | `/public_html/intern.amhtechno.com` |
| **FTP Trial** | `amhtechno.com` | `21` | `amhtechno-ftp-533@amhtechno.com` | `/public_html/trial.amhtechno.com` |
| **SSH Server** | `amhtechno.com` | `4522` | `root` | Akses shell & query MySQL lokal (`amhtechn_intern` / `amhtechn_intrial`) |

---

## Prasyarat di macOS Sequoia

Buka **Terminal** (`zsh`) dan pastikan Xcode Command Line Tools (`git`, `/usr/bin/ssh`) serta Python 3 sudah terpasang. Tidak perlu install package `pip` tambahan karena script di macOS memakai Python standard library murni (`ftplib`, `pty`, `json`).

```zsh
# 1. Install Xcode Command Line Tools jika belum ada
xcode-select --install

# 2. Install Python 3 via Homebrew (jika belum ada)
brew install python

# 3. Cek path Python (Apple Silicon: /opt/homebrew/bin/python3, Intel: /usr/local/bin/python3)
which python3
python3 --version
```

---

## Langkah 1: Clone Repository & Siapkan Folder Config

```zsh
# Sesuaikan lokasi folder project Anda (misal ~/Projects/AMHIntern-V2 atau /Volumes/DataMac/ProjectsX/AMHIntern-V2)
mkdir -p ~/Projects
cd ~/Projects
git clone https://github.com/adiditm/AMHIntern-V2.git
cd ~/Projects/AMHIntern-V2
git checkout security/hardening-php56
```

> **Catatan `server/config.secret.php`:** File `server/config.secret.php` di-ignore oleh Git. Jika dibutuhkan secara lokal, salin manual dari Mac sumber atau download dari server Production lewat FTP setelah Langkah 2 selesai.

Buat folder config Antigravity:

```zsh
mkdir -p ~/.gemini/config
```

---

## Langkah 2: Buat Script MCP FTP (`~/.gemini/config/ftp_amhintern_mcp.py`)

Script ini membaca password dari environment variable `FTP_PASS` (tanpa hardcode password di kode) dan mendukung mode MCP JSON-RPC maupun CLI langsung.

```zsh
cat > ~/.gemini/config/ftp_amhintern_mcp.py <<'EOF'
#!/usr/bin/env python3
"""
FTP MCP Server & CLI for AMHIntern (macOS Sequoia)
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
        "local_root": os.path.abspath(local_root).rstrip("/"),
    }


def get_ftp(cfg=None):
    if cfg is None:
        cfg = get_config()
    ftp = ftplib.FTP(timeout=20)
    ftp.connect(cfg["host"], cfg["port"])
    ftp.login(cfg["user"], cfg["passwd"])
    ftp.set_pasv(True)
    return ftp


def resolve_remote_path(path, cfg):
    path = path.strip() if path else ""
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
    parts = [p for p in remote_dir.split("/") if p]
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
                rel = os.path.relpath(local_full, cfg["local_root"])
                if rel.startswith(".."):
                    rel = os.path.basename(local_full)
                remote_full = resolve_remote_path(rel, cfg)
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
                local_full = resolve_local_path(rel, cfg)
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
                print("Usage: python3 ftp_amhintern_mcp.py upload <local_path> [remote_path]")
                sys.exit(1)
            lp = sys.argv[2]
            rp = sys.argv[3] if len(sys.argv) > 3 else ""
            print(handle_call_tool("ftp_upload_file", {"local_path": lp, "remote_path": rp}))
        elif cmd == "download":
            if len(sys.argv) < 3:
                print("Usage: python3 ftp_amhintern_mcp.py download <remote_path> [local_path]")
                sys.exit(1)
            rp = sys.argv[2]
            lp = sys.argv[3] if len(sys.argv) > 3 else ""
            print(handle_call_tool("ftp_download_file", {"remote_path": rp, "local_path": lp}))
        elif cmd == "read":
            if len(sys.argv) < 3:
                print("Usage: python3 ftp_amhintern_mcp.py read <remote_path>")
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
EOF
chmod +x ~/.gemini/config/ftp_amhintern_mcp.py
```

---

## Langkah 3: Buat Script MCP SSH (`~/.gemini/config/ssh_amhtechno_mcp.py`)

Menggunakan `pty` bawaan Python + `/usr/bin/ssh` macOS (tanpa dependency pihak ketiga) dan membaca `SSH_PASS` dari environment variable (juga mendukung SSH key jika sudah terdaftar di server).

```zsh
cat > ~/.gemini/config/ssh_amhtechno_mcp.py <<'EOF'
#!/usr/bin/env python3
"""
SSH MCP Server & CLI for amhtechno.com (root@amhtechno.com:4522)
Uses Python stdlib pty + /usr/bin/ssh (no third-party dependencies).
"""

import json
import os
import pty
import re
import select
import signal
import sys
import time
import traceback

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

    ssh_args = [
        "/usr/bin/ssh",
        "-T",
        "-p", str(cfg["port"]),
        "-o", "StrictHostKeyChecking=no",
        "-o", "UserKnownHostsFile=/dev/null",
        "-o", "LogLevel=ERROR",
        "-o", "ConnectTimeout=10",
        "-o", "NumberOfPasswordPrompts=1",
        f"{cfg['user']}@{cfg['host']}",
        command,
    ]

    pid, master_fd = pty.fork()
    if pid == 0:
        os.execv("/usr/bin/ssh", ssh_args)
        os._exit(127)

    chunks = []
    sent_pass = False
    deadline = time.time() + timeout
    buf_tail = ""

    try:
        while True:
            remaining = deadline - time.time()
            if remaining <= 0:
                try:
                    os.kill(pid, signal.SIGKILL)
                except OSError:
                    pass
                raise TimeoutError(f"SSH command timed out after {timeout}s")

            rlist, _, _ = select.select([master_fd], [], [], min(0.5, remaining))
            if master_fd in rlist:
                try:
                    data = os.read(master_fd, 4096)
                except OSError:
                    break
                if not data:
                    break
                text = data.decode("utf-8", errors="replace")
                if not sent_pass:
                    buf_tail += text
                    if re.search(r"password:\s*$", buf_tail, re.IGNORECASE):
                        if not cfg["passwd"]:
                            raise ValueError("Server meminta password tetapi SSH_PASS belum diset.")
                        os.write(master_fd, (cfg["passwd"] + "\n").encode("utf-8"))
                        sent_pass = True
                        buf_tail = ""
                        continue
                    elif "\n" in buf_tail:
                        chunks.append(buf_tail)
                        buf_tail = ""
                else:
                    chunks.append(text)
    finally:
        try:
            os.close(master_fd)
        except OSError:
            pass

    _, status = os.waitpid(pid, 0)
    exit_code = os.WEXITSTATUS(status) if os.WIFEXITED(status) else -1

    if buf_tail:
        chunks.append(buf_tail)
    output = "".join(chunks)
    output = re.sub(r"^\r?\n", "", output, count=1)
    output = output.replace("\r\n", "\n")
    return exit_code, output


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
                print("Usage: python3 ssh_amhtechno_mcp.py exec <command>")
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
EOF
chmod +x ~/.gemini/config/ssh_amhtechno_mcp.py
```

---

## Langkah 4: Konfigurasi `~/.gemini/config/mcp_config.json`

Tambahkan 3 entri berikut ke `"mcpServers"` di `~/.gemini/config/mcp_config.json` (jika file sudah ada, gabungkan ke `"mcpServers"` yang sudah ada):

- Ganti `/Users/<USERNAME>` dengan home user macOS Anda (`echo $HOME`)
- Ganti `/Users/<USERNAME>/Projects/AMHIntern-V2` dengan lokasi clone repo Anda
- Untuk **Mac Intel**, ubah `/opt/homebrew/bin/python3` menjadi `/usr/local/bin/python3`
- Isi `<ISI_PASSWORD_FTP>` dan `<ISI_PASSWORD_SSH>` dari `~/.gemini/config/mcp_config.json` di Mac sumber

> **Penting:** Salin nilai `FTP_PASS` **sama persis karakter demi karakter** dari `~/.gemini/config/mcp_config.json` sumber (termasuk spasi di akhir jika memang ada).

```json
{
  "mcpServers": {
    "ftp-amhintern-prod": {
      "command": "/opt/homebrew/bin/python3",
      "args": [
        "/Users/<USERNAME>/.gemini/config/ftp_amhintern_mcp.py"
      ],
      "env": {
        "FTP_HOST": "amhtechno.com",
        "FTP_PORT": "21",
        "FTP_USER": "amhtechno-ftp-533@amhtechno.com",
        "FTP_PASS": "<ISI_PASSWORD_FTP>",
        "FTP_REMOTE_ROOT": "/public_html/intern.amhtechno.com",
        "LOCAL_ROOT": "/Users/<USERNAME>/Projects/AMHIntern-V2"
      }
    },
    "ftp-amhintern-trial": {
      "command": "/opt/homebrew/bin/python3",
      "args": [
        "/Users/<USERNAME>/.gemini/config/ftp_amhintern_mcp.py"
      ],
      "env": {
        "FTP_HOST": "amhtechno.com",
        "FTP_PORT": "21",
        "FTP_USER": "amhtechno-ftp-533@amhtechno.com",
        "FTP_PASS": "<ISI_PASSWORD_FTP>",
        "FTP_REMOTE_ROOT": "/public_html/trial.amhtechno.com",
        "LOCAL_ROOT": "/Users/<USERNAME>/Projects/AMHIntern-V2"
      }
    },
    "ssh-amhtechno-root": {
      "command": "/opt/homebrew/bin/python3",
      "args": [
        "/Users/<USERNAME>/.gemini/config/ssh_amhtechno_mcp.py"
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

Kunci permission file agar tidak bisa dibaca user lain:

```zsh
chmod 600 ~/.gemini/config/mcp_config.json
```

Setelah mengedit `mcp_config.json`, restart Antigravity agar server MCP ter-load ulang.

---

## Langkah 5: Verifikasi Koneksi di `zsh`

```zsh
cd ~/Projects/AMHIntern-V2

# 1. Test FTP list root Production
FTP_PASS='<ISI_PASSWORD_FTP>' FTP_REMOTE_ROOT='/public_html/intern.amhtechno.com' LOCAL_ROOT="$PWD" \
  python3 ~/.gemini/config/ftp_amhintern_mcp.py list

# 2. Contoh download & upload satu file (test jika perlu)
# FTP_PASS='<ISI_PASSWORD_FTP>' LOCAL_ROOT="$PWD" python3 ~/.gemini/config/ftp_amhintern_mcp.py download memstock/withdraw.php
# FTP_PASS='<ISI_PASSWORD_FTP>' LOCAL_ROOT="$PWD" python3 ~/.gemini/config/ftp_amhintern_mcp.py upload memstock/withdraw.php memstock/withdraw.php

# 3. Test SSH status server
SSH_PASS='<ISI_PASSWORD_SSH>' python3 ~/.gemini/config/ssh_amhtechno_mcp.py status

# 4. Test query MySQL read-only via SSH (menggunakan server/config.secret.php di server)
SSH_PASS='<ISI_PASSWORD_SSH>' python3 ~/.gemini/config/ssh_amhtechno_mcp.py exec \
  "php -r 'include \"/home/amhtechno/public_html/intern.amhtechno.com/server/config.secret.php\"; \$m=new mysqli(\"localhost\",\"amhtechn_intern\",DB_PASS_INTERN,\"amhtechn_intern\"); echo json_encode(\$m->query(\"SELECT VERSION() v, NOW() n\")->fetch_assoc()).\"\n\";'"
```

Untuk menargetkan **Trial** lewat CLI, ubah `FTP_REMOTE_ROOT='/public_html/trial.amhtechno.com'`.

---

## Langkah 6: Catatan Khusus macOS Sequoia & Hardening

1. **Izin Folder / Volume Eksternal (macOS Sequoia):** Jika project disimpan di volume eksternal (`/Volumes/...`) atau di `Desktop`/`Documents`, pastikan **Terminal** dan **Antigravity** sudah diberi izin di **System Settings → Privacy & Security → Files and Folders** (atau **Full Disk Access** jika diperlukan).
2. **Jangan pernah commit** `~/.gemini/config/mcp_config.json` atau `server/config.secret.php`, dan jaga permission `chmod 600 ~/.gemini/config/mcp_config.json`.
3. **Opsional — Pakai SSH Key Auth** agar lebih aman dan tidak perlu menyimpan `SSH_PASS`:
   ```zsh
   ssh-keygen -t ed25519 -C "macos-sequoia-amhintern"
   ssh-copy-id -p 4522 root@amhtechno.com
   ```
   Setelah login SSH tanpa password berhasil, hapus atau kosongkan `SSH_PASS` di `mcp_config.json`.
4. **Database langsung (`3306`) & bridge PHP:** Port MySQL `3306` memang ditutup dari luar (`Connection refused`) dan `classes/myrzrbrdg.php` diblokir `403` oleh `.htaccess`. Gunakan jalur **SSH + PHP CLI di server** (contoh pada Langkah 5 poin 4).
