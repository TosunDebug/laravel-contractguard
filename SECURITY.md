# Security / Güvenlik

## English

Use the tool with trusted Composer dependencies installed outside the inspected source tree and with a stable source snapshot. It does not load target bootstrap/autoload files, evaluate target PHP or dispatch HTTP requests. It is not an OS sandbox. Source size/path and hash checks reduce accidental scope mistakes and inconsistent results; they do not prove isolation from a hostile runtime or concurrent filesystem attacker.

Do not post secrets, private source, target paths or exploit details in a public issue. Use GitHub private vulnerability reporting when available; otherwise request a private reporting channel without disclosing the sensitive details. A report should identify the affected version and contain the smallest synthetic reproduction. Release maintenance is limited to the latest 0.1.x line until a broader policy is announced.

## Türkçe

Aracı, hedef kaynağın dışında kurulu güvenilir Composer bağımlılıkları ve sabit kaynak snapshot'ıyla kullanın. Hedef bootstrap/autoload dosyasını yüklemez, hedef PHP'yi çalıştırmaz ve HTTP isteği göndermez. OS sandbox değildir. Boyut/yol/hash kontrolleri yanlış kapsamı ve tutarsız sonucu azaltır; düşmanca runtime veya eşzamanlı dosya sistemi saldırganından izolasyon kanıtı değildir.

Sır, özel kaynak, hedef yol veya istismar ayrıntısını public issue'ya koymayın. Varsa GitHub private vulnerability reporting kullanın; yoksa hassas ayrıntıyı açıklamadan özel kanal isteyin. Etkilenen sürüm ve minimum sentetik yeniden üretim ekleyin. Daha geniş politika açıklanana kadar sürüm bakımı en son 0.1.x serisiyle sınırlıdır.
