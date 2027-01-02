# Upgrading to Sakurairo 3.1

[中文](#中文) · [Changelog](CHANGELOG-3.1.md) · [Block and shortcode reference](SHORTCODES.md)

## English

### Before installing

Use WordPress 6.0 or later and PHP 8.0 or later. Back up the database and the current Sakurairo directory. Keep a copy of any changes you made directly to theme files. Try the upgrade on a staging copy first.

For a preview build, enable local delivery of both critical and other frontend resources under **Resource Control**. Public CDN paths use the exact theme version and may be unavailable until release.

The default Vision directory is `https://s.nmxc.ltd/sakurairo_vision/@3.1/`. The theme upgrades known official defaults once and preserves custom mirrors and custom images. If your mirror is still syncing, you can temporarily use the complete `@3.0/` directory for shared artwork. The theme includes its own login mark, settings logo and favicon.

### Install and check

1. Open **Appearance → Themes → Add New → Upload Theme**. Choose the supplied ZIP and replace the installed Sakurairo theme. Previous candidates already report 3.1.0, so an automatic update notice may not appear.
2. Clear the site’s page cache and the browser cache. Open an existing archive page. Its original template assignment remains valid. The first request discards incompatible archive and statistics data and the next read rebuilds it.
3. Under **Page Options → Template Page Options → Archive Template Settings**, choose **Show Date Archive**, **Show Category Archive**, or both. Turning both off shows the page body when available. Use **Refresh Archive** while signed in as an administrator to clear the caches manually.
4. Check search visibility for a visitor and an administrator, then open a result and use Back. Review the settings for any pages that should appear only in administrator searches.
5. To add **New Shuoshuo** to desktop and mobile user menus, turn on **Shuoshuo shortcut** in **Global Options → Navigation Menu Options**. Only users who can publish posts see the shortcut.

### Check the language

Check **Settings → General → Site Language** in WordPress. Open a signed-out window to see the visitor interface. Signed-in users can choose a different language under **Users → Profile**. The site includes Simplified Chinese, Traditional Chinese, Japanese and French (France) translations. The theme options and Customizer include the two Chinese variants and Japanese.

### Services that need attention

- **SM.MS** moved to S.EE. Enter a new [S.EE API key](https://s.ee/user/developers/) in the comment upload settings. Old tokens are never sent to S.EE. The picker stays hidden until configured. Existing image links remain unchanged.
- **Lsky Pro** continues to use V1 unless you select V2. V2 needs a numeric storage ID from your user group. Enter the token without the Bearer prefix. WordPress users still need permission to upload files.
- **Vaptcha** now uses the V4 SDK. Check your VID, key and language. Try sign-in and commenting on staging before changing production.
- **AI annotations** may make two smaller requests after a truncated segment. The ceiling is 4,096 output tokens per request. The WordPress filter `sakurairo_annotation_output_token_limit` can lower it. Check your provider’s limits and usage.
- **Local music** is optional. Keep audio files outside the replaceable theme directory. Configure the library path and check cover art and lyrics on staging.

If you need to roll back, restore the previous theme files and database backup together, clear caches and verify the original pages.

## 中文

### 安装前

请使用 WordPress 6.0 及以上版本和 PHP 8.0 及以上版本。先备份数据库与 Sakurairo 主题目录，单独保存直接修改过的主题文件。建议先在测试站升级。

使用预览版时，请在资源控制中开启两项本地前端资源选项。公共 CDN 路径包含完整版本号，正式发布前可能无法访问。

默认视觉资源目录为 `https://s.nmxc.ltd/sakurairo_vision/@3.1/`。主题仅在升级时迁移已知的官方默认地址，保留自定义镜像与图片。如果镜像还在同步，可先将视觉资源路径设为完整的 `@3.0/` 目录。主题已自带登录页图标、设置页标志和站点图标。

### 安装与检查

1. 在 **外观 → 主题 → 添加新主题 → 上传主题** 中上传 ZIP，选择替换现有的 Sakurairo。之前的候选版也显示 3.1.0，可能不会收到自动更新提示。
2. 清除页面缓存和浏览器缓存，打开原有归档页。旧时光归档页保留原模板设置。新版首次加载会清除旧归档及统计缓存，下次读取时自动重建。
3. 在 **页面设置 → 模板页面设置 → 归档模板设置** 中分别开关时间和分类归档。两者均关闭时会优先显示页面正文。管理员可在归档页点击刷新归档，手动清除缓存。
4. 分别以访客和管理员身份检查搜索结果，确认页面的搜索权限符合预期。打开一条结果，再用浏览器后退。
5. 在 **全局设置 → 导航菜单设置** 中开启说说快捷入口。有文章发布权限的用户可通过桌面和移动端用户菜单快速发布说说。

### 核对显示语言

在 WordPress 的**设置 → 常规 → 站点语言**中核对默认语言，用未登录的窗口查看访客界面。登录用户可以在**用户 → 个人资料 → 语言**中单独选择。前台提供简体中文、繁体中文、日语和法语（法国）翻译，主题设置和自定义器提供简体中文、繁体中文和日语翻译。

### 第三方服务

- **SM.MS** 已迁移至 S.EE。请在评论上传设置中填写新的 [S.EE API 密钥](https://s.ee/user/developers/)。旧密钥不会发送到 S.EE。配置完成前隐藏上传按钮，已有的图片链接保持不变。
- **兰空图床** 默认沿用 V1。选择 V2 后需要填写用户组对应的数字存储 ID。令牌无需填写 Bearer 前缀。WordPress 用户仍需具备上传文件的权限。
- **Vaptcha** 现使用 V4。请检查 VID、密钥和语言，在测试站验证登录及评论功能。
- **文章注释** 遇到截断时会把该段拆为两个较小的请求重试。每次请求的输出上限为 4,096 个 token，可通过 `sakurairo_annotation_output_token_limit` 过滤器调低。请核对服务商限制和用量。
- **本地曲库** 为可选功能。请将音频文件保存在主题目录以外，填写曲库路径并检查封面和歌词。

如需回退，请一并恢复之前的主题文件及数据库备份，清除缓存后检查原有页面。
