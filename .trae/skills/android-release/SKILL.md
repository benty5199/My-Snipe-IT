---
name: "android-release"
description: "Increments the Android app version, builds the debug APK, deploys it to the NAS download endpoints, and verifies both internal/external download links. Invoke when releasing a new App build to users after code changes."
---

# Android App 发版（构建 + 部署 + 验证）

用于本项目 App（`android/`，Kotlin + Gradle）改动完成后，发一个新 APK 给用户下载安装。覆盖：版本号自增 → 构建 → 上传 NAS → 覆盖登录页下载文件 → 校验下载链接。

## 何时调用

- App 代码改动完成、需要出新版给用户测试时。
- 用户说「发版」「重新打包」「更新 APK」「部署新版本」时。
- 任何对 `android/app/src/` 下源码或资源的改动完成后。

## 固化常量（本项目环境，不要猜）

| 项 | 值 |
|---|---|
| Android 工程根 | `D:\Project\snipe-it\android` |
| 版本文件 | `android/app/build.gradle.kts`（`versionCode` / `versionName`） |
| 构建产物 | `android/app/build/outputs/apk/debug/app-debug.apk` |
| 构建命令 | `.\gradlew.bat --no-daemon assembleDebug`（cwd = android 目录） |
| 部署脚本 | 项目根 `D:\Project\snipe-it\remote-run.ps1` |
| NAS 地址 | `192.168.31.236`（SSH） |
| 项目持久化挂载根（宿主机路径） | `/vol1/docker/Snipe-IT/app`（= 容器内 `/var/www/html`） |
| 目标文件 1（内网下载） | `apk/snipeit-android-internal.apk` |
| 目标文件 2（外网下载） | `apk/snipeit-android-external.apk` |
| 目标文件 3（直链备份） | `public/app-debug-latest.apk` |
| 下载验证 URL | `http://127.0.0.1:8000/apk/internal` 和 `/apk/external` |
| 部署日志输出位置 | 屏幕会显示日志路径，真实结果在 `D:\Project\snipe-it\storage\logs\remote\<时间戳>.log` |

> 注意：登录页的「下载 App」走 `route('apk.download')` → `ApkController` 实际读取 `apk/snipeit-android-{internal,external}.apk`。**必须覆盖这两个文件**，只传 `app-debug-latest.apk` 不够（用户上次踩过这个坑）。

## 步骤

### 1. 版本号自增

读取 `android/app/build.gradle.kts`，找到：
```kotlin
versionCode = NN
versionName = "0.4.XX"
```
- `versionCode` +1（整数递增，保证覆盖安装）。
- `versionName` 最后一段 +1（如 `0.4.28` → `0.4.29`）。
- 用 Edit 改这两行。
- **同步 `apk/version.txt`**：把 `D:\Project\snipe-it\apk\version.txt` 的内容更新为新的 `versionName`（仅版本号一行，如 `0.4.29`）。Web 端 `/app-download` 下载页的「当前版本」徽章读取此文件，不同步会导致页面显示旧版本号。

### 2. 构建

```powershell
.\gradlew.bat --no-daemon assembleDebug 2>&1 | Select-Object -Last 18
```
cwd 必须是 `D:\Project\snipe-it\android`，timeout 给足（600000ms）。

- 成功标志：`BUILD SUCCESSFUL`。
- 失败：看 `What went wrong`，常见：
  - 资源编译错（AAPT error）→ 读具体资源文件修复后重建。
  - style 带点号名触发隐式父继承 → 给 style 补 `parent`。
  - Kotlin 编译错 → 按行号修。
- 屏幕末尾的 `File permission denied: configured=(1,-1)...` 是沙箱对 `C:\windows` 的无害警告，**忽略**，不代表构建失败；以 `BUILD SUCCESSFUL` / exit code 为准。

### 3. 部署到 NAS（一条命令完成上传+覆盖+验证）

```powershell
.\remote-run.ps1 -SshHost 192.168.31.236 `
  -UploadLocalPath 'D:\Project\snipe-it\android\app\build\outputs\apk\debug\app-debug.apk' `
  -UploadRemotePath '/tmp/new-app.apk' `
  -RemoteCommand 'cp /tmp/new-app.apk /vol1/docker/Snipe-IT/app/apk/snipeit-android-internal.apk; cp /tmp/new-app.apk /vol1/docker/Snipe-IT/app/apk/snipeit-android-external.apk; cp /tmp/new-app.apk /vol1/docker/Snipe-IT/app/public/app-debug-latest.apk; rm -f /tmp/new-app.apk; md5sum /vol1/docker/Snipe-IT/app/apk/snipeit-android-internal.apk; curl -s -o /dev/null -w "internal: %{http_code} %{size_download}B\n" --max-time 30 http://127.0.0.1:8000/apk/internal; curl -s -o /dev/null -w "external: %{http_code} %{size_download}B\n" --max-time 30 http://127.0.0.1:8000/apk/external'
```

### 4. 读取真实结果

屏幕会输出日志文件路径（如 `D:\Project\snipe-it\storage\logs\remote\20261217-021055.log`）。用 Read 打开它，确认：
- `internal: 200 <字节数>B`
- `external: 200 <字节数>B`
- 两个字节数一致、与构建产物大小一致（约 7MB）。
- `md5sum` 有输出。

> ⚠️ 多个 `remote-run.ps1` **不能并行**，会因日志同名冲突。必须串行执行。

### 5. 文档同步

若该改动属于某个任务（`docs/<任务名>/ACCEPTANCE.md` 存在），追加一段「发版记录」：版本号、改了什么、验证结果。

### 6. 告知用户

- 新版本号（versionName + versionCode）。
- 两个下载链接：
  - 内网：`http://192.168.31.236:8000/apk/internal`
  - 外网：`http://192.168.31.236:8000/apk/external`
- 提示覆盖安装即可（versionCode 递增无需卸载），响应头已 no-store 不缓存旧版。
- 列出本次改动要点 + 建议用户验证的重点。

## 常见坑（避免重犯）

1. **只覆盖了 `app-debug-latest.apk`** → 用户从登录页下载拿到的还是旧包。必须同时覆盖 `apk/snipeit-android-internal.apk` 和 `apk/snipeit-android-external.apk`。
2. **没升 versionCode** → 覆盖安装后版本号不变，用户以为没更新。每次发版 versionCode 必须 +1。
3. **屏幕 `File permission denied` 误判失败** → 那是沙箱警告，看 `BUILD SUCCESSFUL` 和日志文件。
4. **remote-run 并行** → 日志同名冲突，串行。
5. **`remote-run.ps1` 复杂引号/多行命令** → 建议把命令写进 `.sh` 上传执行（`-UploadLocalPath`/`-UploadRemotePath '/tmp/x.sh' -RemoteCommand 'bash /tmp/x.sh'`），避免 plink 转义错乱；本技能步骤 3 的单行命令已验证可用。
6. **改了 APP_URL / 配置后没清缓存** → 容器每次 restart 会生成 `bootstrap/cache/config.php`，如需查配置先 `php artisan config:clear`（发版 APK 本身不需要，但涉及二维码/URL 时注意）。
