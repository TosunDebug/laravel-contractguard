<?php
declare(strict_types=1);
namespace TosunDebug\ContractGuard;

use Stillat\BladeParser\Document\Document;
use Stillat\BladeParser\Nodes\LiteralNode;
use Stillat\BladeParser\Nodes\EchoNode;
use Stillat\BladeParser\Nodes\DirectiveNode;

/** A deliberately strict static envelope; unknowns never become clean results. */
final class BladeForms
{
    private const VOID_TAGS = ['input','br','hr'];
    private const TAGS = ['html','body','main','section','article','div','form','fieldset','legend','label','span','p',
        'strong','em','small','br','hr','input','button','select','option','ul','ol','li','h1','h2','h3','h4','h5','h6'];
    private const FLOW_PARENTS = ['html','body','main','section','article','div','fieldset'];
    private const PHRASING = ['label','span','strong','em','small','br','input','button','select'];
    private const BOOLEAN_ATTRIBUTES = ['required','disabled','readonly','multiple','selected','checked','autofocus','novalidate','formnovalidate','hidden'];

    public function parse(string $source): array
    {
        if (strtoupper(mb_internal_encoding()) !== 'UTF-8') throw new InputError('unsupported_internal_encoding');
        $map = new SourceMap($source);
        $original = Document::fromText($map->normalized);
        $shadow = Document::fromText($map->projection);
        if ($original->getErrors()->count() || $shadow->getErrors()->count()) throw new Unknown('invalid_blade_syntax');
        if ((string)$original !== $map->normalized || (string)$shadow !== $map->projection) throw new Unknown('source_mapping_unproven');
        $nodes = $original->getNodes()->all(); $copies = $shadow->getNodes()->all();
        if (count($nodes) !== count($copies) || count($nodes) > 10000) throw new Unknown('source_mapping_unproven');
        $blade = []; $ignored = []; $last = -1;
        foreach ($nodes as $i => $node) {
            $span = $map->span($node->position); $other = $copies[$i]; $p = $node->position; $q = $other->position;
            if ($q === null || get_class($node) !== get_class($other) || $p->startOffset !== $q->startOffset || $p->endOffset !== $q->endOffset ||
                $span['normalized'] !== (string)$node || SourceMap::project((string)$node) !== (string)$other || $span['start'] !== $last + 1) throw new Unknown('source_mapping_unproven');
            $last = $span['end'];
            if ($node instanceof LiteralNode) continue;
            if ($node instanceof EchoNode && $node->isRegular()) $kind = 'echo';
            elseif ($node instanceof DirectiveNode && in_array($node->content, ['method','csrf'], true)) $kind = $node->content;
            else throw new Unknown('unsupported_blade_node');
            if ($kind === 'csrf' && trim($span['normalized']) !== '@csrf') throw new Unknown('unsupported_csrf_directive');
            $blade[] = ['kind'=>$kind,'span'=>$span,'inner'=>$node instanceof EchoNode ? $node->innerContent : null];
            $ignored[] = [$span['start'],$span['end']];
        }
        if ($last !== $map->length() - 1) throw new Unknown('source_mapping_unproven');
        $fragments = AsciiFragmentParser::fromProjection($map->projection, $ignored);
        if (count($fragments) > 5000) throw new Unknown('fragment_count_limit');
        $tags = []; $previousEnd = -1;
        foreach ($fragments as $fragment) {
            $span = $map->span($fragment->position); $fp = $fragment->position;
            if ($span['start'] <= $previousEnd) throw new Unknown('overlapping_html_fragments');
            $previousEnd = $span['end'];
            $slice = substr($map->projection, $span['start'], $span['end'] - $span['start'] + 1);
            if ($slice !== $fragment->content || !str_starts_with($slice, '<') || !str_ends_with($slice, '>')) throw new Unknown('source_mapping_unproven');
            $name = $map->span($fragment->name?->position);
            if ($name['normalized'] !== $fragment->tagName || !preg_match('/\A[A-Za-z][A-Za-z0-9]*\z/D', $name['normalized'])) throw new Unknown('unsupported_html_structure');
            $tag = strtolower($name['normalized']);
            if (!in_array($tag, self::TAGS, true)) throw new Unknown('unsupported_html_tag');
            if ($fragment->isSelfClosing && !in_array($tag, self::VOID_TAGS, true)) throw new Unknown('nonvoid_self_closing_tag');
            $attrs = []; $attributeEnd = $name['end'];
            foreach ($fragment->parameters as $attribute) {
                $as = $map->span($attribute->position);
                if ($as['start'] <= $attributeEnd || $as['end'] >= $span['end']) throw new Unknown('source_mapping_unproven');
                $gap = substr($map->projection, $attributeEnd + 1, $as['start'] - $attributeEnd - 1);
                if (!preg_match('/\A[ \t\n]+\z/D', $gap)) throw new Unknown('unsupported_attribute_syntax');
                $attributeEnd = $as['end'];
                if (substr($map->projection, $as['start'], $as['end'] - $as['start'] + 1) !== $attribute->content) throw new Unknown('source_mapping_unproven');
                $parts = explode('=', $as['normalized'], 2); $rawName = $parts[0]; $key = strtolower($rawName);
                if ($rawName !== $attribute->name || !preg_match('/\A[A-Za-z_][A-Za-z0-9_.-]*\z/D', $rawName)) throw new Unknown('unsupported_attribute_name');
                if (array_key_exists($key, $attrs)) throw new Unknown('duplicate_html_attribute');
                if (str_starts_with($key, 'on') || str_starts_with($key, 'hx-') || str_starts_with($key, 'x-') || str_starts_with($key, 'v-')) throw new Unknown('dynamic_html_behavior');
                if (in_array($key, ['form','formaction','formmethod','formenctype','dirname'], true)) throw new Unknown('form_association_or_submitter_override');
                $value = null; $valueStart = null; $valueEnd = null;
                if (count($parts) === 1) {
                    if (!in_array($key, self::BOOLEAN_ATTRIBUTES, true) && !($tag === 'form' && $key === 'method')) throw new Unknown('unsupported_boolean_attribute');
                } else {
                    $encoded = $parts[1]; $quote = $encoded[0] ?? '';
                    if ($quote === '"' || $quote === "'") {
                        if (strlen($encoded) < 2 || substr($encoded, -1) !== $quote || str_contains(substr($encoded, 1, -1), $quote)) throw new Unknown('unsupported_attribute_quoting');
                        $value = substr($encoded, 1, -1); $valueStart = $as['start'] + strlen($rawName) + 2; $valueEnd = $as['end'] - 1;
                    } else {
                        if ($encoded === '' || preg_match('/[\s"\'=<>\x60]/', $encoded)) throw new Unknown('unsupported_attribute_quoting');
                        $value = $encoded; $valueStart = $as['start'] + strlen($rawName) + 1; $valueEnd = $as['end'];
                    }
                }
                $attrs[$key] = ['value'=>$value,'start'=>$valueStart,'end'=>$valueEnd,'span'=>$as];
            }
            $tail = substr($map->projection, $attributeEnd + 1, $span['end'] - $attributeEnd - 1);
            if ($fragment->isSelfClosing) $tail = substr($tail, 0, -1);
            if (!preg_match('/\A[ \t\n]*\z/D', $tail)) throw new Unknown('unaccounted_tag_content');
            if ($fragment->isClosingTag && $attrs !== []) throw new Unknown('closing_tag_attributes');
            if (in_array($tag, ['input','button','select'], true) && isset($attrs['name'])) {
                $value = $attrs['name']['value'];
                if ($value === null || str_contains($value, '{{') || str_contains($value, '@')) throw new Unknown('dynamic_control_name');
                $decodedName = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                if (!preg_match('/\A[A-Za-z_][A-Za-z0-9_.-]*\z/D', $decodedName)) throw new Unknown('unsupported_control_name');
                if (strtolower($decodedName) === '_method') throw new Unknown('raw_method_control');
            }
            if ($tag === 'fieldset' && array_key_exists('disabled', $attrs)) throw new Unknown('disabled_fieldset');
            $tags[] = ['name'=>$tag,'closing'=>$fragment->isClosingTag,'void'=>in_array($tag, self::VOID_TAGS, true),'span'=>$span,'attrs'=>$attrs];
        }
        // Every less-than sign belongs to a validated tag or a parsed Blade region.
        $from = 0;
        while (($i = strpos($map->projection, '<', $from)) !== false) {
            $from = $i + 1; $covered = false;
            foreach ($ignored as [$a,$b]) if ($i >= $a && $i <= $b) { $covered = true; break; }
            foreach ($tags as $tag) if ($i >= $tag['span']['start'] && $i <= $tag['span']['end']) { $covered = true; break; }
            if (!$covered) throw new Unknown('unaccounted_html_markup');
        }
        $stack = []; $forms = []; $active = null;
        foreach ($tags as $tag) {
            $name = $tag['name'];
            if ($tag['closing']) {
                if ($tag['void'] || $stack === [] || end($stack) !== $name) throw new Unknown('unbalanced_html');
                array_pop($stack);
                if ($name === 'form') {
                    if ($active === null) throw new Unknown('unbalanced_form');
                    $forms[$active]['bodyEnd'] = $tag['span']['start']; $forms[$active]['end'] = $tag['span']['end']; $active = null;
                }
                continue;
            }
            if (in_array('p', $stack, true) && !in_array($name, self::PHRASING, true)) throw new Unknown('implicit_html_reparenting');
            if (in_array('select', $stack, true) && $name !== 'option') throw new Unknown('unsupported_select_structure');
            if (in_array('button', $stack, true) && in_array($name, ['input','button','select','form'], true)) throw new Unknown('unsupported_interactive_nesting');
            if ($name === 'form') {
                if ($active !== null) throw new Unknown('nested_form');
                if ($stack !== [] && !in_array(end($stack), self::FLOW_PARENTS, true)) throw new Unknown('unsupported_form_parent');
                $active = count($forms); $forms[] = ['span'=>$tag['span'],'attrs'=>$tag['attrs'],'bodyStart'=>$tag['span']['end'] + 1,'bodyEnd'=>null,'end'=>null,'methods'=>[],'actionEcho'=>null];
            }
            if (!$tag['void']) $stack[] = $name;
        }
        if ($stack !== [] || $active !== null) throw new Unknown('unbalanced_html');
        foreach ($blade as $node) {
            if ($node['kind'] !== 'echo') {
                $parents = [];
                foreach ($tags as $tag) {
                    if ($node['span']['start'] >= $tag['span']['start'] && $node['span']['start'] <= $tag['span']['end']) throw new Unknown('unsupported_directive_location');
                    if ($tag['span']['start'] >= $node['span']['start']) break;
                    if ($tag['closing']) array_pop($parents);
                    elseif (!$tag['void']) $parents[] = $tag['name'];
                }
                if ($parents === [] || end($parents) !== 'form') throw new Unknown('unsupported_directive_location');
            }
            $matched = false;
            foreach ($forms as &$form) {
                if ($node['kind'] === 'echo') {
                    $action = $form['attrs']['action'] ?? null;
                    if ($action !== null && $action['start'] === $node['span']['start'] && $action['end'] === $node['span']['end']) {
                        if ($form['actionEcho'] !== null) throw new Unknown('ambiguous_form_action');
                        $form['actionEcho'] = $node['inner']; $matched = true; break;
                    }
                } elseif ($node['span']['start'] >= $form['bodyStart'] && $node['span']['end'] < $form['bodyEnd']) {
                    if ($node['kind'] === 'method') $form['methods'][] = $node['span']['normalized'];
                    $matched = true; break;
                }
            }
            unset($form);
            if (!$matched) throw new Unknown('unsupported_dynamic_or_directive_location');
        }
        return $forms;
    }
}
