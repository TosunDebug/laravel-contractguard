# Laravel ContractGuard — Türkçe

Sabit form method değeri boş, değersiz veya geçersizse HTML gereğince GET kullanılır. Değerdeki karakter referansları çözülür. Dinamik method ve gönderim düğmesinin geçersiz kılmaları belirsiz kalır.

[![CI](https://github.com/TosunDebug/laravel-contractguard/actions/workflows/ci.yml/badge.svg)](https://github.com/TosunDebug/laravel-contractguard/actions/workflows/ci.yml) [![License: MIT](https://img.shields.io/badge/license-MIT-blue.svg)](../LICENSE)

Uygulamayı ayağa kaldırmadan, Laravel route'unun kabul etmediği bir yöntemle gönderilen Blade formunu bulun. Kurulumdan ([aşağıda](#ayrı-araç-dizinine-kurulum)) sonra, komutun gerçek çıktısı:

```text
# vendor/tosundebug/laravel-contractguard/examples/broken/form.blade.php GET/HEAD route adresine POST gönderiyor:
#   <form action="{{ route('entries.index') }}" method="POST">
$ php vendor/tosundebug/laravel-contractguard/bin/contractguard check --root vendor/tosundebug/laravel-contractguard/examples/broken --inventory vendor/tosundebug/laravel-contractguard/examples/inventory.json --format text
ContractGuard 0.2.0: findings (exit 1)
Scope: static declarations and supplied inventory; runtime behavior is not proven.
form.blade.php:1:1 CG002_METHOD_MISMATCH
Files: 1; forms: 1; findings: 1; unknowns: 0
```

ContractGuard statik Blade form beyanları ile sağlanan Laravel route envanteri arasında iki ilişkiyi denetler:

- **CG001_ROUTE_ABSENT:** literal adlandırılmış route, açıkça tam olarak işaretlenmiş envanterde bulunmuyor.
- **CG002_METHOD_MISMATCH:** desteklenen formun belirsiz olmayan yöntemi, tekil envanter kaydının yöntemlerinde yok.

Sonuç yalnız sağlanan dosya ve envanter kapsamını anlatır. Standart Laravel helper/directive davranışı ile envanter sahibinin tamlık beyanı açık varsayımlardır. Uygulama çalışırlığı, gerçek istekler, validation, kalıcılık ve özel runtime davranışları bu sonuçla kanıtlanmaz.

[English guide](../README.md) · [Kesin kapsam ve JSON sözleşmesi](SCOPE.md)

## Ayrı araç dizinine kurulum

Composer araç kurulumunu **incelenecek uygulamanın dışında** tutun. CLI, hedef kökün içindeki autoload dosyasını yüklemeyi reddeder. Hedef bootstrap veya autoloader dosyasını seçmez.

PHP 8.3+, mbstring ve Composer 2 gerekir. Bağımlılık sınırları Laravel 12/13 içindir; kaynak lockfile PHP 8.4/Laravel 13 geliştirme çözümüdür. Gerçek platform sonuçlarını CI işlerinden kontrol edin.

Paket henüz Packagist'e kayıtlı değil. Ayrı bir araç dizini, etiketli sürümü Composer VCS deposu üzerinden kurabilir:

```sh
mkdir contractguard-tool
cd contractguard-tool
composer init --no-interaction --name=local/contractguard-tool
composer config repositories.contractguard vcs https://github.com/TosunDebug/laravel-contractguard
composer require --no-scripts --no-plugins "tosundebug/laravel-contractguard:0.2.*"
php vendor/tosundebug/laravel-contractguard/bin/contractguard --help
```

Kaynak checkout'unda:

```sh
composer install --no-scripts --no-plugins
php bin/contractguard --version
```

PHP 8.3/Laravel 12 çözümü için:

```sh
composer update --with "laravel/framework:12.*" --no-scripts --no-plugins
```

GitHub kaynak yayını ve Packagist kullanılabilirliği ayrı adımlardır. Depo: [TosunDebug/laravel-contractguard](https://github.com/TosunDebug/laravel-contractguard).

## Çalıştırılabilir örnekler

Kaynak checkout'undan:

```sh
php bin/contractguard check --root examples/healthy --inventory examples/inventory.json
php bin/contractguard check --root examples/broken --inventory examples/inventory.json
php bin/contractguard check --root examples/unknown --inventory examples/inventory.json
```

| Örnek | Beklenen exit | Anlam |
| --- | ---: | --- |
| healthy | 0 | İki kural sağlanan kapsamda temiz. |
| broken | 1 | POST formu sağlanan GET/HEAD route'una yöneliyor. |
| unknown | 3 | Ham hidden _method kontrolü desteklenen yöntem çözümünün dışında. |

Envanter sentetiktir. Paketin kendi güvenilir Laravel route koleksiyonundan envanter üretmek için:

```sh
php examples/export-inventory.php > inventory-demo.json
php bin/contractguard check --root examples/healthy --inventory inventory-demo.json
```

Bu örnek kendi koleksiyonunu oluşturur; uygulama boot etmez veya route dosyası keşfetmez.

## Uygulama denetimi

Güvenilir, ayrı yönetilen ortamdan üretilen envanteri verin:

```sh
php bin/contractguard check \
  --root /path/to/application \
  --inventory /path/to/routes.json \
  --include "resources/views/**/*.blade.php" \
  --exclude "resources/views/archive/**" \
  --format json
```

Windows'ta tek satır veya PowerShell satır devam sözdizimi kullanın. Glob ifadelerinde ileri eğik çizgi kullanılır. Tekrarlanan include seçenekleri varsayılan include'u değiştirir; exclude seçenekleri görünür varsayılanlara eklenir: vendor/**, node_modules/**, .git/**, storage/**.

Varsayılan include **/*.blade.php'dir. Dışlanan dosya/dizinler rapora girer. Boş veya tamamı dışlanmış kapsam exit 3; eksik/okunamayan girdi, reddedilmiş kaynak bağlantısı, bozuk envanter ve limit aşımı exit 2 üretir.

`--format text` okunabilir çıktı sağlar. `--output report.json` yalnız yeni dosyaya yazar; mevcut dosya korunur ve exit 2 döner. Kaynak girdiler salt okunur; çıktıdan önce hash'leri tekrar denetlenir.

## Envanter sözleşmesi

Sürüm 1 JSON için schema_version=1, boolean complete, metadata ve routes listesi gerekir. [English guide'daki tam JSON örneği](../README.md#route-inventory) aynı sözleşmenin örneğidir.

complete, dışa aktaranın/kullanıcının beyanıdır; araç tamlığı veya güncelliği kanıtlamaz. Kısmi envanterde olmayan route unknown'dur. Yinelenen adlar belirsiz kalır; son kayıt yöntem uyuşmazlığını çözüyor görünse de sessizce seçilmez. Yinelenen JSON anahtarları, bozuk şema/yöntemler ve beklenmeyen alanlar reddedilir.

Önceden oluşturulmuş güvenilir RouteCollectionInterface için:

```php
$json = \TosunDebug\ContractGuard\RouteInventoryExporter::export(
    $collection,
    complete: true,
    capturedAt: gmdate('Y-m-d\TH:i:s\Z'),
);
```

Exporter yalnız koleksiyon metadata'sını okur; uygulama başlatmaz veya route dispatch etmez. Adsız route'lar null adla korunur. Framework sürümü Laravel 12.x/13.x, üretici desteklenen değerlerden biri ve zaman UTC olmalıdır. Route adlarının sınırlı ASCII dilbilgisi [SCOPE.md](SCOPE.md) içindedir.

## Destek ve açık belirsizlik

Request form action'ı tek regular Blade echo içindeki `route(name: 'entries.store', absolute: false)`, `route('literal.name', ...)` veya `\route('literal.name', ...)` olmalıdır. PHP ifadesi AST ile ayrıştırılır, çalıştırılmaz. Bu, standart helper varsayımı altında sözdizimi tanımasıdır; uygulamanın helper değiştirmediğinin kanıtı değildir.

GET/POST değerlerinde ASCII büyük/küçük harf farkı yoktur; eksik method GET'tir. Tek literal `@method('PUT'|'PATCH'|'DELETE')`, POST formunun doğrudan çocuğu olmalıdır; varsayılan URL-encoded veya multipart encoding gerekir. Standart davranış [Laravel routing belgesinde](https://laravel.com/docs/13.x/routing#form-method-spoofing) açıklanır. method=dialog non_request sayılır ve request-form kurallarından çıkarılır.

Entity içeren, çevresinde boşluk bulunan veya PATCH gibi farklı native method değerleri bu sürümde unknown'dur. HTML geçersiz-değer varsayılanı uygulanmış gibi gösterilmez; [HTML tanımı](https://html.spec.whatwg.org/multipage/form-control-infrastructure.html#attr-fs-method) ayrı davranışı açıklar.

Doğrulanmış sıradan input/button/select kontrolleri incelenebilir. Ham/encoded _method, karmaşık/dinamik control name, form=, formaction/formmethod/formenctype/dirname, disabled fieldset, event/reactive davranış, yinelenen attribute, iç içe/dengesiz form ve destek dışı markup unknown üretir. Component, include, conditional, raw PHP, script, yorum, textarea/template/foreign markup ve tüm action dışında dinamik echo desteklenmez. Kesin tag/attribute ve konum sınırları [SCOPE.md](SCOPE.md) içindedir.

Dinamik bir template çok sayıda unknown üretebilir. Unknown'ları yok saydıran allow-unknown seçeneği yoktur.

## Sonuç ve CI

| Exit | Durum | Anlam |
| --- | --- | --- |
| 0 | scoped_clean | Seçilen kapsamda bulgu veya unknown yok. |
| 1 | findings | Kapsam içinde en az bir kanıtlı bulgu var. |
| 2 | invalid | Girdi/işleme/limit/çıktı hatası. |
| 3 | incomplete | Kesin bulgu yok, çözülemeyen kapsam var. |

Girdi hatası önceliklidir. Bulgu ve unknown birlikteyse exit 1 döner; incomplete=true korunur. Rapor göreli dosya yolu, özgün UTF-8 byte konumu, birden başlayan codepoint satır/sütunu, kaynak/envanter hash'i, sabit diagnostic kodu ve not_evaluated alanlarını içerir. Ham satır, form değeri, absolute path ve environment değişkeni çıkarılmaz.

Araç OS sandbox değildir; render edilmiş DOM'u, erişilebilirliği veya uygulamanın çalıştığını kanıtlamaz.

## Geliştirme ve doğrulama

```sh
composer validate --strict
php tests/lint.php
composer test
php tests/benchmark.php
```

Testler iki kuralı, unknown'ları, UTF-8/CRLF konumlarını, gerçek CLI exit/çıktılarını, kaynak değişmezliğini, hedef autoload marker'larını, bağlantı reddini ve güvenilir framework export/import/compiler davranışını kapsar. CI matrisi Ubuntu PHP 8.3/Laravel 12, Ubuntu PHP 8.4/Laravel 13 ve Windows PHP 8.4/Laravel 13 olarak yapılandırılmıştır. Yapılandırma, başarılı koşum kanıtı değildir; gerçek iş sonuçları esas alınır.

Benchmark sentetik 100 form/500 route ile üç ölçüm yapar; hedef medyan 5 saniyenin ve peak memory 256 MiB'ın altıdır. Evrensel hız vaadi değildir.

## Ücretli tamamlayıcı

[Route Compare](https://tools.webboss.com.tr/tr/tools/route-compare) bu projeden ayrı, ücretli bir üründür. Sürümler arası php artisan route:list çıktısını karşılaştır. Silinen rotayı, kaybolan auth’u, yeni zorunlu alanı gör; CI’da derlemeyi durdur. Satış henüz açılmadı. Bu depo ücretsiz ve MIT lisanslı kalır.

## Lisans ve kaynak kökeni

MIT; [LICENSE](../LICENSE). Bağımlılıklar kendi lisansları altında kalır; [THIRD_PARTY_NOTICES.md](../THIRD_PARTY_NOTICES.md). Kod özgün uygulama ve sentetik fixture'lardan oluşur; özel uygulama kodu/verisi dahil değildir.

Uygulama ve incelemede AI desteği kullanılmıştır. Ajan incelemesi insan bakımcı onayı değildir. Değişiklikler dar kapsamı korumalı, gerçek yeniden üretim eklemeli ve iki dildeki belgeleri güncellemelidir.
