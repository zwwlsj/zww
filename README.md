# 初源CHAT

一个基于 `HTML + CSS + JavaScript + PHP + PDO + SQLite` 的即时通讯平台 V1。

## 已实现功能

- 用户注册、登录、退出、个人资料修改、密码修改
- 好友搜索、好友申请、同意/拒绝、删除好友、黑名单接口
- 私聊、群聊、文字消息、附件上传、消息收藏、消息撤回
- 鱼干钱包、转账、签到、连续签到奖励、任务奖励、流水记录
- 商城商品浏览、购买、我的商品、主题/气泡/头像框启用
- AI 助手基础对话，支持后续配置外部 AI 接口
- 管理后台统计、用户列表、商品列表、订单列表
- iOS 液态玻璃风格前端界面

## 默认环境

- PHP 8+
- SQLite 默认开箱即用

## 启动方式

```bash
php -S 127.0.0.1:8080 -t /workspace
```

浏览器访问：

- `http://127.0.0.1:8080/`

## 默认管理员账号

- 邮箱：`admin@chuyuan.chat`
- 密码：`admin123456`

## 项目结构

- `index.html`：前端主入口
- `assets/css/style.css`：全站 Liquid Glass 样式
- `assets/js/app.js`：前端交互和 API 调用
- `api/index.php`：后端统一接口入口
- `core/`：数据库、响应、认证、初始化
- `modules/`：业务模块实现
- `storage/database.sqlite`：SQLite 数据库文件
- `uploads/`：附件上传目录
- `docs/superpowers/specs/2026-05-17-chuyuanchat-design.md`：设计文档

## 说明

- 默认使用 Session + Bearer Token 混合认证
- 目前消息实时性采用手动刷新和短轮询思路，未接入 WebSocket
- SMTP、AI 等配置目前通过 `system_configs` 表预留
- 项目优先保证 V1 主链路可用，朋友圈、红包高级玩法、复杂商城特权仍可继续扩展
