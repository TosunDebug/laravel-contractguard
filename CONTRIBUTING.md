# Contributing / Katkı

## English

Keep changes within the two documented rules. Provide a small synthetic reproduction, expected finding/unknown/exit behavior and tests for both defective and clean declarations. Never turn unsupported syntax into a clean result to make a test pass. A new syntax feature needs original byte-position proof, adversarial ambiguity controls and updated scope documentation.

Run composer validate --strict, php tests/lint.php, composer test and the benchmark. Platform/dependency claims require the actual matrix result. Do not copy private application code, secrets, customer data or restricted tests. Preserve licenses and dependency provenance.

AI assistance is allowed when disclosed. Authors remain responsible for the implementation and evidence. Agent review must be identified as agent review; it is not human approval. Include English and Turkish explanations with the same scope, commands, actual results and unexecuted limitations. Use SECURITY.md for sensitive findings.

## Türkçe

Değişiklikleri belgelenen iki kural kapsamında tutun. Küçük sentetik yeniden üretim, beklenen bulgu/unknown/exit davranışı ve bozuk/temiz beyan testleri ekleyin. Test geçsin diye destek dışı sözdizimini temiz saymayın. Yeni sözdizimi özgün byte konumu kanıtı, belirsizlik karşı örnekleri ve güncel kapsam belgesi gerektirir.

composer validate --strict, php tests/lint.php, composer test ve benchmark çalıştırın. Platform/bağımlılık iddiası gerçek matris sonucu gerektirir. Özel uygulama kodu, sır, müşteri verisi veya kısıtlı test kopyalamayın. Lisans ve bağımlılık kökenini koruyun.

Beyan edildiğinde AI desteği kullanılabilir; uygulama ve kanıttan yazar sorumludur. Ajan incelemesi ajan incelemesi olarak belirtilir, insan onayı değildir. English/Türkçe açıklamalarda aynı kapsam, komutlar, gerçek sonuçlar ve çalıştırılmamış sınırlar yer almalıdır. Hassas bulgular için SECURITY.md kullanın.
