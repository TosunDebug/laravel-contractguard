# Changelog

## 0.2.0

### English

Recognize named PHP arguments in Laravel route helper calls and check literal names even when arguments are reordered.

### Türkçe

Laravel route yardımcısında adlandırılmış PHP argümanlarını tanır. Argümanlar farklı sırada verilse de sabit rota adlarını denetler.

## 0.1.2

### English

- Resolve literal form method character references and HTML's GET default for invalid, empty or valueless methods. Dynamic methods and submitter overrides remain unknown.

### Türkçe

- Sabit form method değerindeki HTML karakter referanslarını ve geçersiz, boş veya değersiz method için HTML GET varsayılanını değerlendir. Dinamik method ve gönderim düğmesinin geçersiz kılmaları belirsiz kalır.

## 0.1.1

### English

- Require Carbon 3.17.0 or later when resolving Laravel dependencies. No changes to Blade checks or report fields.

### Türkçe

- Laravel bağımlılıkları kurulurken Carbon 3.17.0 veya üzeri gerekir. Blade denetimleri ve rapor alanları aynı kaldı.

## 0.1.0 — initial release candidate

### English

- Add scoped CG001 route-absence and CG002 method-mismatch checks.
- Add supplied inventory validation/export, AST literal extraction and original UTF-8/CRLF source positions.
- Preserve unknowns for unsupported or ambiguous declarations.
- Add JSON/text CLI, strict exits, bounded inputs, isolated tool installation and exclusive output.
- Add synthetic examples, real framework/CLI tests and an explicit compatibility matrix.

### Türkçe

- Kapsamı sınırlı CG001 route yokluğu ve CG002 yöntem uyuşmazlığı kontrolleri.
- Sağlanan envanter doğrulama/export, AST literal çıkarımı ve özgün UTF-8/CRLF konumları.
- Destek dışı/belirsiz beyanlarda görünür unknown.
- JSON/text CLI, kesin exit kodları, sınırlı girdiler, ayrı araç kurulumu ve mevcut dosyayı koruyan çıktı.
- Sentetik örnekler, gerçek framework/CLI testleri ve açık uyumluluk matrisi.
