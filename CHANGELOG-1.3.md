# 更新日志

## 1.3.0 (2026-12-22)

### 新增

- `Model\MediaInterface` 契约，用于抽离实体实现
- `Form\Guesser\MediaTypeGuesser`，为 `MediaInterface` 类型的属性自动推断 `MediaType` 表单类型
- `Dto\MediaQueryDto`，媒体列表支持按名称模糊、格式、MIME 及 MIME 前缀（`type`）筛选，格式与 MIME 支持传入数组
- 按规则别名派发的独立保存事件（`MediaSaveEvent::getName()`），便于针对单个规则监听
- 为 `uploaded_at`、`mime`、`extension` 建立索引

### 变更

- `Entity\Media` 更名为 `AbstractMedia`，并改为映射超类，由项目自行继承实现
- 配置项 `siganushka_media.media_class` 改为必填，且必须实现 `MediaInterface`，不再默认指向内置实体
- 实体不再使用 `ResourceTrait`，主键 `id` 直接在 `AbstractMedia` 中声明，原内置的 `readOnly` 与 `ORM\Cache` 设定不再自动继承
- `Doctrine\MediaListener` 更名为 `Doctrine\MediaRemoveListener`，删除文件失败时记录日志而不是静默忽略
- `MediaSaveEvent::getMedia()` 返回 `MediaInterface`，`MediaManagerInterface::save()` 返回 `MediaInterface`
- 媒体列表默认按 `uploadedAt`、`id` 排序
- 图片缩放默认上限由 `1920 * 7680` 调整为 `3840 * 8640`
- 图片缩放改为单次处理，同时完成 EXIF 自动旋转与动图（多帧）支持
- 哈希判重与临时文件清理内联到 `MediaManager`，命中相同哈希时仅更新 `uploadedAt`
- 依赖 `siganushka/generic-bundle: ^1.3` 与 `siganushka/doctrine-contracts: ^1.3`
- 显式依赖 `doctrine/doctrine-bundle: ^2.18|^3.0`

### 移除

- `EventListener\MediaCheckListener`（哈希判重移至 `MediaManager`）
- `EventListener\MediaClearListener`（临时文件清理移至 `MediaManager`）
- `Siganushka\MediaBundle\Doctrine\MediaListener`

### 修复

- 媒体哈希改为在事件构造时快照，避免缩放、压缩等监听器改写文件后哈希变化
- 远程抓取与文件名规范化中的 SSRF、超大 Data URI 与不安全文件名问题
- `LocalStorage` 越界路径校验，删除前对 URL 路径做解码
- 上传请求体类型误判、原始临时文件残留
- 媒体预览的 XSS 问题与 HTML5 `video` 标签未闭合
- 多帧图片的元数据从首帧读取
- `MigrateCommand` 分批迁移、复合主键与空表处理，并加固反射调用
- 移除已废弃的 `curl_close()` 调用
- 兼容 `Symfony` 8.2 的独立 `AssetMapperBundle` 与混合配置（`true` 与数组并存）
