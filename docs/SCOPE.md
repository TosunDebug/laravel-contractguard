# Version 1 scope and report contract

## Assumptions and finding boundary

The checker inspects static source declarations using standard Laravel global route helper and built-in method directive semantics. It does not establish runtime helper bindings, conditional reachability, rendered DOM, route inventory freshness/completeness, custom providers/macros, middleware, JavaScript, validation or persistence.

CG001 is limited to a supported request form with literal named-route syntax and an explicitly complete supplied inventory. CG002 needs one matching supplied route and an unambiguous supported effective method. Dialog forms are non_request and excluded from both request-form rules. Unknown file structure prevents findings from that file; independently analyzable files may still produce findings.

## Static HTML envelope

Accepted tags: html, body, main, section, article, div, form, fieldset, legend, label, span, p, strong, em, small, br, hr, input, button, select, option, ul, ol, li, h1–h6. Non-void tags require explicit balanced closes; void tags are input/br/hr. Optional-end-tag recovery and general browser tree construction are unsupported. Forms cannot nest. Restricted parent/paragraph/select/button rules reject ambiguous implicit restructuring.

Tag and attribute names must be unchanged ASCII identifiers. Attribute names are case insensitive for duplicate detection. Values may be quoted or bounded unquoted tokens; whitespace around the equals sign and complex escaping may be unknown. Boolean attributes: required, disabled, readonly, multiple, selected, checked, autofocus, novalidate, formnovalidate and hidden.

The form method attribute may also be valueless. Literal values are HTML-entity decoded before case-insensitive matching; missing, empty and invalid values resolve to GET under HTML's enumerated attribute rules. Values containing an ampersand after decoding remain unknown because semicolon-less references have different parsing rules. Blade expressions in the method attribute remain unknown.

Any form/formaction/formmethod/formenctype/dirname attribute, on*/hx-/x-/v- behavior, disabled fieldset, duplicate attribute, unsupported tag, source mapping failure or unaccounted markup is unknown. Control names are decoded for HTML entities, then must use a simple ASCII identifier; _method names are unknown even when encoded. Array-like, whitespace and dynamic control names remain unknown.

Regular echoes are supported only when they occupy a form's entire action value. @csrf and @method must be direct form children. Other Blade constructs, PHP, comments, scripts, textarea, templates, foreign namespaces and custom tags are unknown. A literal @method on POST supports PUT/PATCH/DELETE only, with default URL-encoded or multipart encoding. Multiple directives or other encodings are unknown.

## Source positions

Inputs are validated UTF-8. CRLF/CR is normalized in memory. Character boundaries map back to original byte ranges. Two parser passes must agree on node classes/ranges/roundtrips; ASCII projection is used for structural positions only. Original text supplies semantic values. Structural names must match original slices. Library line/column fields are not trusted.

Report line/column are one-based Unicode codepoint units, not grapheme or UTF-16/LSP units. byte_offset is zero-based in the original bytes. An unknown file without a proven position has null line/column/byte_offset. Raw text is never included in the public report.

## Inventory v1

Required envelope keys: schema_version (integer 1), complete (boolean), metadata (object), routes (array). No unknown fields or duplicate JSON object keys.

metadata: framework_version matches 12.x.y or 13.x.y; generated_by is laravel_route_collection or supplied_json; captured_at is an actual UTC date/time formatted YYYY-MM-DDTHH:MM:SSZ.

Each route: name is null or 1–128 ASCII letters/digits/underscore/dot/colon/hyphen; methods is a non-empty unique list of bounded uppercase method tokens; uri is a string up to 2048 bytes; domain is an optional nullable string up to 2048 bytes. Metadata text containing control characters is rejected. URI/domain are not emitted as report payload. HTTP method tokens start with A–Z and have at most 32 characters from the explicitly supported token grammar in Inventory.php. Unusual tokens outside it are rejected instead of guessed.

Duplicate named routes produce unknowns; no record wins silently. The exporter retains unnamed routes and serializes the collection deterministically.

## Resource and filesystem limits

Per source: 1 MiB. Inventory: 8 MiB and 10,000 route rows. Selected sources: 1,000 files and 32 MiB total. Traversal: 10,000 entries. Parser: 10,000 nodes / 5,000 fragments; PHP expression: 8 KiB. Limit errors/unknowns are visible; no truncated clean report is emitted.

Source links/reparse escapes are rejected or explicitly excluded without traversal. Inputs are rehashed before output. This is a best-effort consistency check, not a filesystem sandbox or a guarantee against concurrent hostile filesystem replacement. Use trusted isolated tool dependencies and a stable source snapshot. The CLI rejects an installation autoloader inside the target root before loading it; the library API assumes the caller already controls its runtime.

## Report v1

Top-level fields: schema_version, tool_version, status, exit_code, incomplete, scope, inventory, source_files, checked_rules, summary, findings, unknowns, diagnostics, not_evaluated.

A finding includes rule_id, severity=error, confidence=proven_within_supplied_scope, relative source coordinates, route_name and a fixed evidence_basis. Method mismatches add observed_method/allowed_methods. CG001 also exposes that complete is a caller assertion. Unknowns and input diagnostics carry fixed codes.

Exit priority: invalid 2; findings 1 (incomplete retained if unknowns); incomplete 3; scoped_clean 0. Empty/fully excluded source scope is incomplete. Valid static files with no forms may be scoped_clean with forms_analyzed=0, which is not an application-level pass.

JSON is deterministic for identical inputs and options. Sorting uses path/line/column/rule. No current timestamp, absolute root, source line, field value, environment variable or filesystem exception text is added. Inventory timestamps are validated supplied metadata. Output files are created exclusively; existing files are preserved.

## Fragment parser adapter

The internal ASCII adapter runs the same Stillat fragment parser on the validated one-byte projection. It changes only current/next/previous character access, using direct bytes instead of repeated UTF-8 prefix sums. It accepts only ASCII projection input and ordered, disjoint validated Blade ranges. Original node identity, fragment/attribute identity, byte roundtrips and semantic unknown gates remain mandatory. Differential fixtures compare the resulting fragments, attributes and positions with the original parser. The adapter is internal, not a supported public API.
