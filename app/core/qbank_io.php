<?php
declare(strict_types=1);

/**
 * Moodle-compatible Question Bank Import/Export helpers.
 * Supports: Moodle XML (.xml), Moodle GIFT (.gift/.txt), JSON (.json), and CSV (.csv).
 */

function qbank_export_moodle_xml(array $questions, array $optsByQ): string
{
    $dom = new DOMDocument('1.0', 'UTF-8');
    $dom->formatOutput = true;

    $quizEl = $dom->createElement('quiz');
    $dom->appendChild($quizEl);

    foreach ($questions as $q) {
        $opts = $optsByQ[(int) $q['id']] ?? [];
        $qtype = $q['qtype'];
        $xmlType = $qtype === 'truefalse' ? 'truefalse' : 'multichoice';

        $qEl = $dom->createElement('question');
        $qEl->setAttribute('type', $xmlType);
        $quizEl->appendChild($qEl);

        // Name
        $nameEl = $dom->createElement('name');
        $nameTxt = $dom->createElement('text');
        $nameTxt->appendChild($dom->createTextNode(mb_strimwidth($q['question_text'], 0, 80, '...')));
        $nameEl->appendChild($nameTxt);
        $qEl->appendChild($nameEl);

        // Question text
        $qtEl = $dom->createElement('questiontext');
        $qtEl->setAttribute('format', 'plain_text');
        $qtTxt = $dom->createElement('text');
        $qtTxt->appendChild($dom->createTextNode((string) $q['question_text']));
        $qtEl->appendChild($qtTxt);
        $qEl->appendChild($qtEl);

        // General feedback (explanation)
        $gfEl = $dom->createElement('generalfeedback');
        $gfEl->setAttribute('format', 'plain_text');
        $gfTxt = $dom->createElement('text');
        $gfTxt->appendChild($dom->createTextNode((string) ($q['explanation'] ?? '')));
        $gfEl->appendChild($gfTxt);
        $qEl->appendChild($gfEl);

        // Default grade
        $dgEl = $dom->createElement('defaultgrade', (string) ((float) $q['default_mark']));
        $qEl->appendChild($dgEl);

        if ($xmlType === 'multichoice') {
            $qEl->appendChild($dom->createElement('single', $qtype === 'single' ? 'true' : 'false'));
            $qEl->appendChild($dom->createElement('shuffleanswers', 'true'));
        }

        $correctCount = 0;
        foreach ($opts as $o) {
            if ((int) $o['is_correct'] === 1) {
                $correctCount++;
            }
        }
        $correctFrac = $correctCount > 0 ? round(100.0 / $correctCount, 5) : 100;

        foreach ($opts as $idx => $o) {
            $ansEl = $dom->createElement('answer');
            $isCorr = (int) $o['is_correct'] === 1;
            $ansEl->setAttribute('fraction', $isCorr ? (string) $correctFrac : '0');
            $ansEl->setAttribute('format', 'plain_text');

            $ansText = $qtype === 'truefalse'
                ? ($idx === 0 ? 'true' : 'false')
                : (string) $o['option_text'];

            $tNode = $dom->createElement('text');
            $tNode->appendChild($dom->createTextNode($ansText));
            $ansEl->appendChild($tNode);
            $qEl->appendChild($ansEl);
        }
    }

    return (string) $dom->saveXML();
}

function qbank_parse_moodle_xml(string $xmlContent): array
{
    $prev = libxml_use_internal_errors(true);
    $xml = simplexml_load_string($xmlContent);
    libxml_clear_errors();
    libxml_use_internal_errors($prev);

    if (!$xml) {
        return [];
    }

    $parsed = [];
    foreach ($xml->question as $qNode) {
        $typeAttr = strtolower((string) $qNode['type']);
        if (!in_array($typeAttr, ['multichoice', 'truefalse'], true)) {
            continue;
        }

        $qtext = trim(strip_tags((string) ($qNode->questiontext->text ?? '')));
        if ($qtext === '') {
            continue;
        }
        $explanation = trim(strip_tags((string) ($qNode->generalfeedback->text ?? '')));
        $defaultMark = max(0.5, (float) ($qNode->defaultgrade ?? 1.0));

        $options = [];
        $correctCount = 0;
        foreach ($qNode->answer as $aNode) {
            $frac = (float) ($aNode['fraction'] ?? 0);
            $txt = trim(strip_tags((string) ($aNode->text ?? '')));
            if ($txt === '') {
                continue;
            }
            if ($typeAttr === 'truefalse') {
                $low = strtolower($txt);
                if ($low === 'true') {
                    $txt = current_lang() === 'en' ? 'True' : 'Đúng';
                } elseif ($low === 'false') {
                    $txt = current_lang() === 'en' ? 'False' : 'Sai';
                }
            }
            $isCorrect = $frac > 0;
            if ($isCorrect) {
                $correctCount++;
            }
            $options[] = ['text' => $txt, 'is_correct' => $isCorrect];
        }

        if (count($options) < 2 || $correctCount === 0) {
            continue;
        }

        if ($typeAttr === 'truefalse') {
            $qtype = 'truefalse';
        } else {
            $singleStr = strtolower(trim((string) ($qNode->single ?? 'true')));
            $qtype = ($singleStr === 'false' || $correctCount > 1) ? 'multiple' : 'single';
        }

        $parsed[] = [
            'qtype' => $qtype,
            'question_text' => $qtext,
            'explanation' => $explanation,
            'default_mark' => $defaultMark,
            'options' => $options,
        ];
    }

    return $parsed;
}

function qbank_gift_escape(string $text): string
{
    return str_replace(['\\', '~', '=', '#', '{', '}'], ['\\\\', '\\~', '\\=', '\\#', '\\{', '\\}'], $text);
}

function qbank_export_gift(array $questions, array $optsByQ): string
{
    $lines = ["// MoodLAP Moodle GIFT Export (" . date('Y-m-d H:i') . ")", ''];
    foreach ($questions as $idx => $q) {
        $opts = $optsByQ[(int) $q['id']] ?? [];
        $qtype = $q['qtype'];
        $title = 'Q' . ($idx + 1);
        $qtext = qbank_gift_escape(trim((string) $q['question_text']));
        $expl = trim((string) ($q['explanation'] ?? ''));

        if ($qtype === 'truefalse') {
            $isTrue = !empty($opts[0]) && (int) $opts[0]['is_correct'] === 1;
            $block = "::$title:: $qtext {" . ($isTrue ? 'TRUE' : 'FALSE');
            if ($expl !== '') {
                $block .= '####' . qbank_gift_escape($expl);
            }
            $block .= '}';
            $lines[] = $block;
            $lines[] = '';
            continue;
        }

        $correctCount = 0;
        foreach ($opts as $o) {
            if ((int) $o['is_correct'] === 1) {
                $correctCount++;
            }
        }

        $lines[] = "::$title:: $qtext {";
        foreach ($opts as $o) {
            $txt = qbank_gift_escape(trim((string) $o['option_text']));
            $isCorr = (int) $o['is_correct'] === 1;
            if ($qtype === 'multiple') {
                $pct = $isCorr ? round(100 / max(1, $correctCount), 2) : -round(100 / max(1, count($opts) - $correctCount), 2);
                $lines[] = "  ~%{$pct}%$txt";
            } else {
                $prefix = $isCorr ? '=' : '~';
                $lines[] = "  {$prefix}$txt";
            }
        }
        if ($expl !== '') {
            $lines[] = '  ####' . qbank_gift_escape($expl);
        }
        $lines[] = '}';
        $lines[] = '';
    }

    return implode("\n", $lines);
}

function qbank_parse_gift(string $giftContent): array
{
    $content = str_replace("\r\n", "\n", $giftContent);
    // Strip comment lines starting with //
    $content = preg_replace('/^\s*\/\/.*$/m', '', $content);
    // Split into blocks separated by one or more blank lines
    $blocks = preg_split('/\n\s*\n+/', trim($content));
    $parsed = [];

    foreach ($blocks as $block) {
        $block = trim($block);
        if ($block === '' || str_starts_with($block, '$CATEGORY:')) {
            continue;
        }
        // Strip optional ::Title:: prefix
        $block = preg_replace('/^::.*?::\s*/s', '', $block);
        // Find outermost { ... }
        if (!preg_match('/^(.*?)\{(.*)\}\s*$/s', $block, $m)) {
            continue;
        }
        $qtext = trim(strip_tags(str_replace(['\\{', '\\}', '\\=', '\\~', '\\#'], ['{', '}', '=', '~', '#'], $m[1])));
        $ansBody = trim($m[2]);
        if ($qtext === '' || $ansBody === '') {
            continue;
        }

        // Extract optional #### general feedback
        $explanation = '';
        if (preg_match('/####(.*)$/s', $ansBody, $fm)) {
            $explanation = trim($fm[1]);
            $ansBody = trim(substr($ansBody, 0, strpos($ansBody, '####')));
        }

        // Check True/False format: T, F, TRUE, FALSE
        $upperAns = strtoupper(preg_replace('/#.*$/s', '', $ansBody));
        $upperAns = trim($upperAns);
        if (in_array($upperAns, ['T', 'TRUE', 'F', 'FALSE'], true)) {
            $isTrue = in_array($upperAns, ['T', 'TRUE'], true);
            $parsed[] = [
                'qtype' => 'truefalse',
                'question_text' => $qtext,
                'explanation' => $explanation,
                'default_mark' => 1.0,
                'options' => [
                    ['text' => current_lang() === 'en' ? 'True' : 'Đúng', 'is_correct' => $isTrue],
                    ['text' => current_lang() === 'en' ? 'False' : 'Sai', 'is_correct' => !$isTrue],
                ],
            ];
            continue;
        }

        // Parse choice items prefixed by = or ~
        preg_match_all('/([=~])\s*(?:%(-?\d+(?:\.\d+)?)%)?\s*([^=~]+)/s', $ansBody, $matches, PREG_SET_ORDER);
        $options = [];
        $correctCount = 0;
        $hasPercent = false;

        foreach ($matches as $cm) {
            $sym = $cm[1];
            $pctStr = $cm[2];
            $rawOpt = trim($cm[3]);
            // Remove inline option feedback after #
            $optParts = explode('#', $rawOpt, 2);
            $optText = trim($optParts[0]);
            if ($optText === '') {
                continue;
            }
            $isCorr = false;
            if ($sym === '=') {
                $isCorr = true;
            } elseif ($pctStr !== '') {
                $hasPercent = true;
                $isCorr = ((float) $pctStr) > 0;
            }
            if ($isCorr) {
                $correctCount++;
            }
            $options[] = ['text' => $optText, 'is_correct' => $isCorr];
        }

        if (count($options) < 2 || $correctCount === 0) {
            continue;
        }

        $qtype = ($correctCount > 1 || ($hasPercent && !str_contains($ansBody, '='))) ? 'multiple' : 'single';
        $parsed[] = [
            'qtype' => $qtype,
            'question_text' => $qtext,
            'explanation' => $explanation,
            'default_mark' => 1.0,
            'options' => $options,
        ];
    }

    return $parsed;
}
