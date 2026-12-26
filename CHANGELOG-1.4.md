# 更新日志

## 1.4.0 (未发布)

### 变更

- 媒体列表接口改为向分页器传递 `Query`（而非 `QueryBuilder`），使 `MediaRepository::prepareQuery()` 钩子生效

### 弃用

- `MediaRepository::createQueryBuilderFromDto()`，改用 `createQueryBuilderWithQueryDto()`，将在 2.0 移除
