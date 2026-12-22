# Media bundle for symfony

[![Build Status](https://github.com/siganushka/media-bundle/actions/workflows/ci.yaml/badge.svg)](https://github.com/siganushka/media-bundle/actions/workflows/ci.yaml)
[![Latest Stable Version](https://poser.pugx.org/siganushka/media-bundle/v/stable)](https://packagist.org/packages/siganushka/media-bundle)
[![Latest Unstable Version](https://poser.pugx.org/siganushka/media-bundle/v/unstable)](https://packagist.org/packages/siganushka/media-bundle)
[![License](https://poser.pugx.org/siganushka/media-bundle/license)](https://packagist.org/packages/siganushka/media-bundle)

媒体上传与管理组件：规则校验、文件命名、图像缩放与压缩、存储适配、表单类型以及一组 REST 接口。

### 安装

```bash
$ composer require siganushka/media-bundle
```

> 本包在 `recipes-contrib` 中提供了配方。`Flex` 提示是否执行 `contrib` 配方时请选择 `y`（或先在 `composer.json` 中设置 `extra.symfony.allow-contrib: true`），否则不会生成配置文件与实体，且因 `media_class` 为必填项导致应用无法启动。

### 配置

```yaml
# ./config/packages/siganushka_media.yaml

siganushka_media:
    media_class: App\Entity\Media
    rules:
        user_photo:
            constraint: image
            constraint_options: { maxSize: 2M }
            resize: 240
            optimize: 70
        safety_video:
            constraint: file
            constraint_options: { mimeTypes: 'video/*', maxSize: 8M }
```

- `media_class`：媒体实体类，必填，必须实现 `Siganushka\MediaBundle\Model\MediaInterface`
- `storage`：存储实现，默认为 `Siganushka\MediaBundle\Storage\LocalStorage`
- `naming`：默认文件命名策略，可用占位符 `yy`、`yyyy`、`m`、`mm`、`d`、`dd`、`timestamp`、`random`、`random:{LENGTH}:{START}`、`rule`、`ext`、`original_name`、`original_ext`
- `rules`：上传规则集合，键名即规则别名
  - `constraint`：校验约束，可简写为 `file`、`image`、`video`，也可传入任意 `Symfony\Component\Validator\Constraints\File` 子类
  - `constraint_options`：传递给校验约束的选项
  - `naming`：覆盖默认命名策略
  - `resize`：图像缩放，整数简写等同于同时设置 `max_width` 与 `max_height`，默认上限为 `3840 * 8640`（需 `ext-imagick`）
  - `optimize`：图像压缩，整数简写等同于设置 `quality`（需 `spatie/image-optimizer`）

### 实体

组件只提供映射超类，需要在项目中继承：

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

更新数据库结构：

```bash
$ php bin/console doctrine:schema:update --force
```

### 路由

```yaml
# ./config/routes.yaml

siganushka_media:
    resource: "@SiganushkaMediaBundle/config/routes.php"
    prefix: /api
    stateless: true
```

| 方法     | 路径             | 说明                                   |
| -------- | ---------------- | -------------------------------------- |
| `GET`    | `/media`         | 媒体列表，支持 `name`、`extension`、`mime`、`type`、`page`、`size` |
| `POST`   | `/media`         | 上传媒体，提交 `rule` 与 `file` 字段    |
| `GET`    | `/media/{hash}`  | 媒体详情                               |
| `DELETE` | `/media/{hash}`  | 删除媒体（同时删除存储中的文件）       |

> `name` 为模糊匹配，`extension` 与 `mime` 支持传入数组，`type` 按 MIME 前缀匹配（如 `type=image/`）。

### 表单

引入表单主题：

```yaml
# ./config/packages/twig.yaml

twig:
    form_themes:
        - '@SiganushkaMedia/form_theme_bootstrap5.html.twig'
```

使用 `MediaType`，通过 `rule` 选项指定上传规则：

```php
// ./src/Form/UserProfileType.php

use Siganushka\MediaBundle\Form\Type\MediaType;

class UserProfileType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('photo', MediaType::class, [
                'label' => 'res.user.photo',
                'rule' => 'user_photo',
                'constraints' => new NotBlank(),
            ])
        ;
    }
}
```

> 属性类型为 `MediaInterface`（或其实体实现）时，`MediaTypeGuesser` 会自动推断 `MediaType`，无需显式指定。
> 提交值支持媒体 `hash`，也支持 `https://example.com/uploads/foo.jpg?hash=xxx` 形式的完整 URL。
> 需要前端异步上传时，可使用 `Siganushka\MediaBundle\Form\MediaUploadType`，配合 [AssetMapper](https://symfony.com/doc/current/frontend/asset_mapper.html) 与 [StimulusBundle](https://symfony.com/bundles/StimulusBundle/current/index.html) 实现拖拽上传与预览。

### 使用

```php
use Siganushka\MediaBundle\MediaManagerInterface;

class UserController
{
    public function __construct(private readonly MediaManagerInterface $mediaManager)
    {
    }

    public function __invoke(): void
    {
        $media = $this->mediaManager->save('user_photo', '/path/to/photo.jpg');

        // ...
    }
}
```

> 同一规则内相同源文件只保存一次，重复保存时仅更新 `uploadedAt`。

### 存储

默认使用 `LocalStorage`，文件保存到 `%kernel.project_dir%/public`，可通过参数调整：

```yaml
# ./config/services.yaml

parameters:
    siganushka_media.storage_dir: '%kernel.project_dir%/public'
```

同时内置以下存储实现，需先安装对应 SDK：

| 实现               | 依赖                       |
| ------------------ | -------------------------- |
| `AliyunOssStorage`  | `aliyuncs/oss-sdk-php`     |
| `HuaweiObsStorage`  | `obs/esdk-obs-php`         |

```yaml
# ./config/services.yaml

services:
    Siganushka\MediaBundle\Storage\AliyunOssStorage:
        arguments:
            $accessKeyId: '%env(ALIYUN_ACCESS_KEY_ID)%'
            $accessKeySecret: '%env(ALIYUN_ACCESS_KEY_SECRET)%'
            $endpoint: 'oss-cn-hangzhou.aliyuncs.com'
            $bucket: '%env(ALIYUN_BUCKET)%'
```

```yaml
# ./config/packages/siganushka_media.yaml

siganushka_media:
    media_class: App\Entity\Media
    storage: Siganushka\MediaBundle\Storage\AliyunOssStorage
```

### 迁移

将现有字段中的图片迁移为媒体实体：

```bash
$ php bin/console siganushka:media:migrate
```

> 命令会交互式询问实体类、来源字段、目标字段与上传规则，支持远程 URL 与本地相对路径，分批处理并跳过已迁移的数据。
