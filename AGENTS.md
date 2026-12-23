# 文派素格（WPSlug）代理执行契约

- 仓元真源：`wenpai-plugin.json`（`slug=wpslug` / `channel=wenpai` / `multisite_profile=M1`）
- 品牌与文档链接：插件内所有面向用户的文档与帮助链接统一指向 `https://wpcy.com/document`（写作源在 `docs.cocobook.com`，经 `wpdocs` 渲染至 `wpcy.com`）；产品主页为 `https://wpcy.com/slug`。
- 统一验证入口：
  - `bash scripts/gate.sh lint`
  - `bash scripts/gate.sh test`
  - `bash scripts/gate.sh package`
  - `bash scripts/gate.sh verify-all`
- 结构与工程红线：
  - 单业务 PHP 文件 `<=500L`，严格遵守模块化单测行数预算。
  - 严禁修改 `lib/wenpai-admin-ui/`，保持 `VENDOR_MANIFEST.sha256` 校验 100% 完整。
  - 严禁暂存 `vendor/`、`node_modules/`、`.codegraph/`、`build/`、`dist/` 或 `__pycache__/`。
  - 严禁在常规渲染钩子执行同步外部 HTTP 请求；多站点配置读写遵循 `MultisiteOptionStore`。
- 仓库专项红线：正式中文品牌名永远为「文派素格」（WPSlug），严禁把品牌名覆写为功能名「文派别名」（集群记忆 #19508）；核心改动须确保 WordPress Playground Playwright E2E 回归通过。
