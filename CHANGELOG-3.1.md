# Sakurairo 3.1「春日影」

[升级指南与迁移说明](UPGRADE-3.1.md) · [English](#english) · [Shortcodes and editor blocks](SHORTCODES.md)

## 中文

### 搜索与阅读

- 在桌面和移动端实时预览搜索结果。通过键盘切换内容类型，查看匹配数量，在完整结果页筛选、翻页或清除条件。没有匹配结果时，仍可在原页继续搜索。
- 归档页可以按年份、分类或两者展示文章。年份和分类卡片共用文章列表和统计。已使用旧版时光归档模板的页面可直接继续使用。
- 调整区块编辑器和前台的标题、列表、表格、引用、图片和预格式文本样式，适配深色模式和窄屏。
- 搜索、菜单、目录和弹窗关闭时回到触发位置。支持减少动态效果。PJAX 前进和后退会恢复各次访问的滚动位置，百度统计记录当前页面路径及查询参数。

### 写作与互动

- 15 个古腾堡区块涵盖 18 个短代码。GitHub 卡片可设置缓存时长。改进折叠、时间线、进度条、视频和示例代码的显示，保留旧内容的编辑能力。
- 说说支持快速发布、多图、独立管理及按月浏览。可为有发布权限的用户在头像菜单中启用快捷入口。多作者站点按作者显示头像。
- 评论图片上传支持 S.EE 和兰空图床 V2。保留 V1，支持批量上传、失败后重试及连续选择同一文件。
- 文章注释遇到截断响应时会拆分该段重试一次。只有完整结果才会替换已有注释。
- APlayer 支持带封面、歌词和自定义播放列表的本地曲库。

### 兼容性与维护

- 修复缺少排序优先级的友链分类消失、评论及友链变更后统计未刷新、格式化浏览数相加出错等问题。
- 保留编辑器设定的链接打开方式。改进评论等级、隐私设置、验证码流程和登录选项。Vaptcha 使用 V4 和语言选择器。
- 修复追番列表翻页、深色模式加载提示、社交图标切换及预格式文本被误判为代码的问题。
- 新版首次加载时刷新旧归档与站点统计缓存。后台和项目说明采用 3.1 标志。
- 修复移动端页脚遮挡搜索结果、从文章返回时列表位置偏移，以及随机封面重复请求和手动换图时显示旧图的问题。
- 补齐前台、主题设置和自定义器译文。修正法语导航、勋章、图片上传提示，以及英语和法语的友链申请表单反馈。
- 更新了手写字标、车窗横幅和站点图标。旧版官方视觉资源路径会迁移到 3.1，自定义镜像地址保留不变。修复了默认字体请求只加载第一款字体的问题。

## English

### Search and reading

- Preview matches on desktop and mobile. Switch between result types with the keyboard, check counts and refine a paginated search without losing the query when there are no matches.
- Show a date archive, a category archive or both. Cards share the same post list and totals. Pages assigned to the older Timearchive template keep working.
- Headings, lists, tables, quotations, images and preformatted blocks have consistent styles in the editor and on the site, including dark mode and narrow screens.
- Search, menus, the table of contents and dialogs close toward their triggers and respect reduced motion. PJAX restores scroll positions for each history entry. Baidu Analytics receives the current path and query.

### Publishing and comments

- Fifteen Gutenberg blocks cover all eighteen theme shortcodes. GitHub cards have configurable caching. Collapsible content, timelines, progress bars, video embeds and literal examples render more reliably. Existing blocks remain editable.
- Publish Shuoshuo updates with multiple images, manage them separately and browse them by month. Authors can use an optional Quick Post link in the user menu. Each update shows its own author’s avatar.
- Comment image uploads support S.EE and Lsky Pro V2 alongside V1. Batch order is preserved and the same file can be selected again after a failure.
- If a response is truncated, annotation generation can retry the affected segment in two smaller pieces. Only a complete result replaces existing annotations.
- APlayer can use a local library with cover art, lyrics and an optional [playlist file](user/modules/PLAYLIST.html).

### Compatibility and maintenance

- Friend-link categories without a priority remain visible. The homepage refreshes counts when bookmarks or approved comments change. Totals use raw view counts.
- Links respect the editor’s target. Comment levels, privacy controls, verification flows and login options have been updated. Vaptcha now uses V4 and a language selector.
- Fixes cover Bangumi pagination, dark loading indicators, social sliders and accidental highlighting of preformatted blocks.
- The first load refreshes older archive and statistics caches. The theme options and repository pages use the 3.1 artwork.
- The mobile footer no longer covers search results. Going back from an article restores the list position near the footer. Random covers load once on the first visit, and manual changes bypass the cached image.
- Updated translations for the site, theme options and Customizer. French navigation, achievement and upload messages now recognize the WordPress locale. The friend-link form gives feedback in English and French.
- The new handwritten wordmark, train banner and favicon ship with the theme. Existing official Vision defaults move to 3.1. Custom mirrors are preserved. The default Google Fonts request now loads all three families.

### Photography

Spenser Sembrat on Unsplash photographed the [cherry blossoms](https://unsplash.com/photos/4Z4SvuZfzPQ) and the [passing train](https://unsplash.com/photos/UVUfxDQ2KQY).
