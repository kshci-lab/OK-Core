<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../php/connect_db.php';
require_once __DIR__ . '/../php/knowledge_group_access.php';
require_once __DIR__ . '/../php/discussion_transcript_reader.php';

function assert_transcript_evidence(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

if (!$mysqli instanceof mysqli) throw new RuntimeException('Test DB unavailable.');
$mysqli->query('CREATE TEMPORARY TABLE externalized_contents (
    externalized_contents_id INT PRIMARY KEY, externalized_type VARCHAR(32), deleted INT, group_id INT,
    source_system VARCHAR(32), source_id VARCHAR(64), source_user_ref VARCHAR(32), title VARCHAR(255),
    selected_contents TEXT, raw_payload TEXT
)');
$mysqli->query('CREATE TEMPORARY TABLE shared_nodes (
    fragment_source_type VARCHAR(32), knowledge_fragment_id INT, knowledge_group_id INT, deleted INT
)');
$payload = json_encode(['okdiag_provenance' => [
    'selected_source_turns' => [
        ['turn_id' => '21', 'speaker' => 'Speaker', 'timestamp' => '2026-12-01T09:00:00Z', 'text' => ' Original <text> '],
        ['turn_id' => '22', 'text' => '  '],
    ],
    'knowledge_trace' => ['private_metadata' => 'not part of the response'],
]], JSON_THROW_ON_ERROR);
$stmt = $mysqli->prepare("INSERT INTO externalized_contents VALUES
    (10, 'discussion', 0, 100, 'OKDiag', 'draft', 'okdiag-ai', 'AI example', 'Flat excerpt', ?),
    (11, NULL, 0, 200, NULL, NULL, NULL, NULL, 'Legacy excerpt', NULL),
    (12, 'discussion', 1, 100, 'OKDiag', 'deleted', 'okdiag-ai', 'Deleted', 'Hidden', NULL),
    (13, 'discussion', 0, 100, 'OKDiag', 'wrong-author', 'other', 'Wrong author', 'Hidden', NULL),
    (14, NULL, 0, 100, NULL, NULL, NULL, NULL, 'Revoked share', NULL),
    (15, NULL, 0, 100, NULL, NULL, NULL, NULL, '', NULL)");
$stmt->bind_param('s', $payload);
$stmt->execute();
$stmt->close();
$mysqli->query("INSERT INTO shared_nodes VALUES
    ('discussion', 10, 200, 0), ('discussion', 11, 100, 0), ('experience', 11, 200, 0),
    ('discussion', 13, 100, 0), ('discussion', 14, 100, 1), ('discussion', 15, 100, 0)");

try {
    $okdiag = discussion_transcript_shared_fragment($mysqli, '10', '100');
    $legacy = discussion_transcript_shared_fragment($mysqli, '11', '100');
    assert_transcript_evidence($okdiag !== null && $legacy !== null, 'Sanctioned OKDiag and typed legacy shares must resolve.');
    foreach ([['10', '200'], ['11', '200'], ['12', '100'], ['13', '100'], ['14', '100']] as [$id, $group]) {
        assert_transcript_evidence(discussion_transcript_shared_fragment($mysqli, $id, $group) === null,
            'Wrong groups, colliding experience IDs, deleted rows, and invalid OKDiag identity must be rejected.');
    }

    $result = discussion_transcript_for_fragment($okdiag, '10', '100');
    assert_transcript_evidence($result['scope'] === 'saved_evidence' && $result['sessions'] === [] && $result['page'] === null,
        'Saved evidence cannot claim session coverage.');
    assert_transcript_evidence($result['utterances'] === [[
        'turn_id' => '21', 'speaker_name' => 'Speaker', 'uttered_at' => '2026-12-01T09:00:00Z',
        'utterance_text' => ' Original <text> ', 'is_linked' => true,
    ]], 'Return original stored text and selected metadata only.');

    $legacyResult = discussion_transcript_for_fragment($legacy, '11', '100');
    assert_transcript_evidence($legacyResult['utterances'] === [['utterance_text' => 'Legacy excerpt', 'is_linked' => true]],
        'A legacy excerpt must not acquire inferred speaker or session metadata.');
    foreach ([$okdiag, $legacy] as $fragment) {
        try {
            discussion_transcript_for_fragment($fragment, '10', '100', 'arbitrary-session');
            throw new RuntimeException('Saved evidence returned an unrelated session.');
        } catch (DiscussionTranscriptException $exception) {
            assert_transcript_evidence($exception->httpStatus === 403, 'Unrelated session must be forbidden.');
        }
    }
    try {
        discussion_transcript_for_fragment(discussion_transcript_shared_fragment($mysqli, '15', '100'), '15', '100');
        throw new RuntimeException('Empty evidence should not produce a transcript.');
    } catch (DiscussionTranscriptException $exception) {
        assert_transcript_evidence($exception->errorCode === 'DISCUSSION_SAVED_EVIDENCE_MISSING', 'Missing evidence needs a clear error.');
    }
    echo "PASS: separate evidence scope, original text, typed sharing, group isolation and unrelated session rejection.\n";
} finally {
    $mysqli->close();
}
