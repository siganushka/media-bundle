# 从 1.2 升级到 1.3

## 实体

- `Siganushka\MediaBundle\Entity\Media` 更名为 `AbstractMedia`，并改为映射超类

  组件不再提供可直接使用的实体，需要项目自行继承：

  ```php
  // ./src/Entity/Media.php

  namespace App\Entity;

  use Doctrine\ORM\Mapping as ORM;
  use Siganushka\MediaBundle\Entity\AbstractMedia;
  use Siganushka\MediaBundle\Repository\MediaRepository;

  #[ORM\Entity(repositoryClass: MediaRepository::class)]
  class Media extends AbstractMedia
  {
  }
  ```

  原实体上的 `readOnly` 与 `#[ORM\Cache]` 不再内置，如需只读或二级缓存语义请在自定义实体上自行声明：

  ```php
  #[ORM\Entity(repositoryClass: MediaRepository::class, readOnly: true)]
  #[ORM\Cache(usage: 'NONSTRICT_READ_WRITE')]
  class Media extends AbstractMedia
  {
  }
  ```

- 实体新增 `uploaded_at` 列，并为 `uploaded_at + id`、`mime`、`extension` 建立索引

  升级后需更新数据库结构，旧数据的 `uploaded_at` 为空，媒体列表按该字段排序，建议回填历史数据。

## 配置

- `siganushka_media.media_class` 改为必填，未配置会导致容器编译失败（缺少必填项）

  ```yaml
  # ./config/packages/siganushka_media.yaml

  siganushka_media:
      media_class: App\Entity\Media
  ```

  配置值必须实现 `Siganushka\MediaBundle\Model\MediaInterface`，否则容器编译阶段抛出 `The value must be instanceof ...`。

## 事件与监听器

- 移除 `Siganushka\MediaBundle\EventListener\MediaCheckListener`

  哈希判重已内联到 `MediaManager::save()`，命中相同哈希时直接复用已有记录并更新 `uploadedAt`。

- 移除 `Siganushka\MediaBundle\EventListener\MediaClearListener`

  临时文件清理已内联到 `MediaManager::save()` 的 `finally` 分支。

- `Siganushka\MediaBundle\Doctrine\MediaListener` 更名为 `MediaRemoveListener`

  监听实体由 `media_class` 决定，仍通过 `doctrine.orm.entity_listener` 注册，无需手动调整。

- 新增按规则别名派发的保存事件

  除原有的 `MediaSaveEvent` 类事件外，保存时还会派发 `Siganushka\MediaBundle\Event\MediaSaveEvent::<rule>`，可用 `MediaSaveEvent::getName($rule)` 拼装事件名，便于只监听单个规则。

- `MediaSaveEvent::getMedia()` 改为返回 `MediaInterface`

  `MediaManagerInterface::save()` 同步改为返回 `MediaInterface`，如需访问自定义实体请自行断言类型。

## 哈希与缩放

- 媒体哈希改为在事件构造时基于源文件快照计算

  缩放、压缩等监听器改写文件不再影响哈希，同一源文件在同一规则下始终得到相同哈希。若业务曾依赖缩放后的内容哈希，请重新核对历史数据。

- 图片缩放默认上限由 `1920 * 7680` 调整为 `3840 * 8640`

  如需保持旧行为，请显式配置：

  ```yaml
  siganushka_media:
      rules:
          foo:
              constraint: image
              resize:
                  max_width: 1920
                  max_height: 7680
  ```

- 缩放改为单次处理，同时完成 EXIF 自动旋转与动图（多帧）支持，输出统一按 85 的质量压缩。

## 表单与查询

- 新增 `Form\Guesser\MediaTypeGuesser`

  属性类型为 `MediaInterface`（或其实体实现）时可省略显式指定 `MediaType`，由表单猜测器自动推断。

- 媒体列表接口新增筛选参数

  `GET /media` 支持 `name`（模糊）、`extension`、`mime`（支持传入数组）与 `type`（MIME 前缀，如 `image/`），分页参数为 `page` 与 `size`。

## 依赖

- `siganushka/generic-bundle` 升级到 `^1.3`
- 新增显式依赖 `doctrine/doctrine-bundle: ^2.18|^3.0`
- 仍依赖 `siganushka/doctrine-contracts: ^1.3`，实体继续使用其 `CreatableTrait`
