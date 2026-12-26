<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset=".wordpress-org/og-1200x630-dark.png">
    <source media="(prefers-color-scheme: light)" srcset=".wordpress-org/og-1200x630.png">
    <img alt="文派素格（WPSlug）" src=".wordpress-org/og-1200x630.png" width="100%">
  </picture>
</p>

# 文派素格（WPSlug）

文派素格（WPSlug）是一款面向 WordPress 的固定链接别名转换插件（当前版本 `1.3.3`），可将文章、页面、分类法与新上传媒体文件的中文及多语种标题自动转换为清晰可读的拼音或英文别名，兼顾站点规范化管理与搜索引擎友好度。

## 核心功能

- **本地拼音转换**：内置轻量拼音转换引擎，无需配置外部 API 密钥即可离线生成规范的中文拼音别名。
- **跨语言音译与转写**：支持将多语种非拉丁字符自动转写为规范的 ASCII URL 别名，适应多语言内容发布。
- **Google / 百度翻译接入**：按需选择并配置 Google 翻译或百度翻译接口；当外部服务不可用或超时时，自动回退至本地拼音，保障发布流程不中断。
- **可选文派心思语义模式**：安装并配置文派心思（WPMind）后，可启用语义模式生成更贴合内容主题的英文或拼音别名，未启用或服务不可用时自动回退至本地拼音。
- **实时预览与编辑保护**：后台工具页与编辑器均支持实时预览别名效果；插件默认仅对尚无别名的新内容自动生成，不会覆盖已有或手动填写的别名。
- **媒体新上传文件名转换**：自动规范新上传媒体文件的文件名，仅作用于新上传文件，不会回溯重命名已有媒体库附件。
- **安全批量迁移**：后台提供显式批量转换工具，支持按文章类型与分类法筛选迁移，同时提供 `wp slug` WP-CLI 命令集（`status`、`preview`、`convert`、`doctor`）。
- **多站点支持**：支持 WordPress 多站点按子站独立配置与网络级选项管理；网络卸载时逐站清理插件设置项，完整保留站点已有文章、分类与媒体别名。

## 界面预览

![文派素格概览工作台](.wordpress-org/screenshot-1.png)

## 运行要求

- WordPress 6.0 及以上（已测试至 7.2）
- PHP 7.4 及以上（需启用 `mbstring` 与 `JSON` 扩展）

## 安装与使用

1. 下载最新发行版安装包，在 WordPress 后台进入「插件 → 安装插件 → 上传插件」并上传激活，或将 `wpslug` 目录上传至 `/wp-content/plugins/` 后激活。
2. 激活后进入后台「设置 → 别名」（或文派主菜单下的「文派素格」）选择转换模式、分隔符与生效范围。
3. 云端翻译接口仅在管理员主动选择并填写密钥后启用；批量转换属于显式迁移操作，建议在备份站点数据后执行。
4. 插件内置文派更新通道（`https://updates.wenpai.net`），可在 WordPress 后台直接检查并接收版本更新。

## 在线试用

无需本地部署，直接在浏览器中通过文派体验场（WordPress Playground）打开预装环境试用：

- [在文派体验场试用文派素格](https://play.wenpai.net/playground.html?blueprint-url=https://play.wenpai.net/blueprints/wpslug.json&brand=wenpai)

## 相关链接

- 产品主页：https://wpcy.com/slug
- 使用文档：https://wpcy.com/document
- 更新日志：https://wpcy.com/changelog/wpslug
- 社区支持：https://meta.cyberforums.com/c/wenpai/2

## 开发验证

```bash
bash scripts/gate.sh verify-all
```

如需运行完整的静态分析与端到端测试，可按需执行：

```bash
composer install
composer phpcs
composer phpstan
npm ci
npm run test:php
```

## 开源许可

本项目基于 [GPLv2 or later](LICENSE) 开源许可发布。
