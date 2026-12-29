<?php

namespace Tests\Unit;

use App\Services\AdminExerciseStudioService;
use App\Support\Questions\QuestionParser;
use Tests\TestCase;

class AdminExerciseStudioTest extends TestCase
{
    public function test_figma_question_types_contains_all_14_types_split_into_auto_and_teacher(): void
    {
        $types = QuestionParser::figmaQuestionTypes();

        $this->assertCount(14, $types);
        $auto = array_values(array_filter($types, fn ($t) => $t['group'] === 'auto'));
        $teacher = array_values(array_filter($types, fn ($t) => $t['group'] === 'teacher'));

        $this->assertCount(9, $auto);
        $this->assertCount(5, $teacher);
        $this->assertSame('01', $auto[0]['code']);
        $this->assertSame('09', $auto[7]['code']);
        $this->assertSame('ox', $auto[8]['code']);
        $this->assertSame('10', $auto[8]['number']);
        $this->assertSame('04', $teacher[0]['code']);
        $this->assertSame('10', $teacher[1]['code']);
        $this->assertSame('11', $teacher[1]['number']);
        $this->assertSame('13', $teacher[4]['code']);
        $this->assertSame('14', $teacher[4]['number']);
    }

    public function test_ox_question_validates_round_trips_and_auto_grades(): void
    {
        $parser = new QuestionParser();
        $studio = new AdminExerciseStudioService($parser);

        $invalid = $studio->validateStudioPayload('ox', [
            'prompt' => 'Chọn O nếu nhận định đúng, X nếu nhận định sai.',
            'content' => '민수 씨는 매일 버스로 학교에 가요.',
            'correct_index' => null,
        ]);
        $this->assertFalse($invalid['valid']);
        $this->assertSame('Chưa lưu được: chưa chọn O hoặc X.', $invalid['toast']);
        $this->assertSame('Chưa chọn O hoặc X. Bấm nút tròn bên trái lựa chọn đúng.', $invalid['errors']['correct'] ?? null);

        $postItem = $studio->toQuestionParserPostItem('ox', [
            'prompt' => 'Chọn O nếu nhận định đúng, X nếu nhận định sai.',
            'content' => '민수 씨는 매일 버스로 학교에 가요.',
            'correct_index' => 0,
            'explanation' => 'Minsu đi học bằng xe buýt mỗi ngày nên đáp án là O.',
        ]);
        $resolved = $parser->resolveQuestionFromPost($postItem, 'post_practice');
        $this->assertSame('choice', $resolved['question_type']);
        $this->assertSame('a', $resolved['correct_answer']);
        $this->assertSame(['O', 'X'], $parser->decodeChoiceOptions($resolved));
        $this->assertSame('ox', $parser->resolveFigmaTypeCode($resolved));
        $this->assertSame('X – O', $parser->resolveFigmaTypeLabel($resolved));

        $extracted = $studio->extractStudioDataFromRow($resolved, 'ox');
        $this->assertSame('Chọn O nếu nhận định đúng, X nếu nhận định sai.', $extracted['prompt']);
        $this->assertSame('민수 씨는 매일 버스로 학교에 가요.', $extracted['content']);
        $this->assertSame(['O', 'X'], $extracted['options']);
        $this->assertSame(0, $extracted['correct_index']);
        $this->assertSame('Minsu đi học bằng xe buýt mỗi ngày nên đáp án là O.', $extracted['explanation']);

        $grader = new \App\Support\StudentQuizGrader($parser);
        $qWithId = array_merge($resolved, ['id' => 101]);
        $evalOk = $grader->evaluate([101 => 'a'], [$qWithId]);
        $evalBad = $grader->evaluate([101 => 'b'], [$qWithId]);
        $this->assertSame(1, $evalOk['correct']);
        $this->assertSame(100, $evalOk['score']);
        $this->assertSame(0, $evalBad['correct']);
        $this->assertSame(0, $evalBad['score']);
    }

    public function test_fill_blanks_bracket_parser_and_alternatives_grading(): void
    {
        $parser = new QuestionParser();

        $parsed = $parser->parseFillBlanksBracketTemplate('저는 가족[이] 네 명 있어요. 아버지[와] 어머니[가] 있어요.');
        $this->assertSame('저는 가족___ 네 명 있어요. 아버지___ 어머니___ 있어요.', $parsed['template']);
        $this->assertSame(['이', '와', '가'], $parsed['answers']);

        // Also supports raw ___ placeholders pasted from Word
        $fromWord = $parser->parseFillBlanksBracketTemplate('저는 ___ 학교에 ___ 가요.');
        $this->assertSame('저는 ___ 학교에 ___ 가요.', $fromWord['template']);
        $this->assertSame(['', ''], $fromWord['answers']);

        // Reconstruct bracket notation for authoring
        $this->assertSame(
            '저는 가족[이] 네 명 있어요. 아버지[와] 어머니[가] 있어요.',
            $parser->formatFillBlanksBracketTemplate($parsed['template'], $parsed['answers'])
        );

        // Alternative answers grading
        $row = [
            'question_type' => 'fill_blanks',
            'options_json' => json_encode([
                'fill_blanks' => [
                    'template' => $parsed['template'],
                    'answers' => ['이', '와', '가'],
                    'alternatives' => ['', '하고', ''],
                ],
            ], JSON_UNESCAPED_UNICODE),
        ];

        $this->assertTrue($parser->gradeFillBlanksSubmission($row, json_encode(['blanks' => ['이', '하고', '가']], JSON_UNESCAPED_UNICODE)));
        $this->assertFalse($parser->gradeFillBlanksSubmission($row, json_encode(['blanks' => ['이', '에서', '가']], JSON_UNESCAPED_UNICODE)));

        $score = $parser->scoreFillBlanksSubmission($row, json_encode(['blanks' => ['이', '하고', '는']], JSON_UNESCAPED_UNICODE), 9.0);
        $this->assertSame(2, $score['correct_count']);
        $this->assertSame(6.0, $score['earned']);
    }

    public function test_choice_supports_up_to_h_and_essay_translate_round_trips_losslessly(): void
    {
        $parser = new QuestionParser();
        $studio = new AdminExerciseStudioService($parser);

        // Type 01 with 5 options (A-E) selecting E
        $postItem01 = $studio->toQuestionParserPostItem('01', [
            'prompt' => 'Chọn đáp án đúng',
            'content' => '문장에 알맞은 답을 고르세요.',
            'options' => ['A1', 'B2', 'C3', 'D4', 'E5'],
            'correct_index' => 4,
            'explanation' => 'Đáp án E đúng',
        ]);
        $resolved01 = $parser->resolveQuestionFromPost($postItem01, 'post_practice');
        $this->assertSame('choice', $resolved01['question_type']);
        $this->assertSame('e', $resolved01['correct_answer']);
        $this->assertSame('01', $parser->resolveFigmaTypeCode($resolved01));
        $this->assertSame(
            ['prompt' => 'Chọn đáp án đúng', 'content' => '문장에 알맞은 답을 고르세요.'],
            $parser->decodeFigmaQuestionFields($resolved01)
        );

        // Type 11 (Tự luận · Dịch nhiều câu) round trip
        $postItem11 = $studio->toQuestionParserPostItem('11', [
            'prompt' => 'Dịch những câu sau sang tiếng Hàn.',
            'grammar_note' => 'Sử dụng đuôi câu -아/어요',
            'sentences' => [
                ['prompt' => 'Tôi đi học lúc 7 giờ.', 'reference' => '저는 7시에 학교에 가요.', 'points' => 2.5],
                ['prompt' => 'Hôm nay trời đẹp.', 'reference' => '오늘 날씨가 좋아요.', 'points' => 2.5],
            ],
        ]);
        $resolved11 = $parser->resolveQuestionFromPost($postItem11, 'post_practice');
        $this->assertSame('fill', $resolved11['question_type']);
        $this->assertSame('11', $parser->resolveFigmaTypeCode($resolved11));
        $this->assertSame([], $parser->decodeChoiceOptions($resolved11));

        $extracted11 = $studio->extractStudioDataFromRow($resolved11, '11');
        $this->assertSame('Dịch những câu sau sang tiếng Hàn.', $extracted11['prompt']);
        $this->assertSame('Sử dụng đuôi câu -아/어요', $extracted11['grammar_note']);
        $this->assertCount(2, $extracted11['sentences']);
        $this->assertSame('Tôi đi học lúc 7 giờ.', $extracted11['sentences'][0]['prompt']);
        $this->assertSame(5.0, $postItem11['points']);
        $this->assertSame(2.5, $extracted11['sentences'][0]['points']);
        $this->assertSame(2.5, $extracted11['sentences'][1]['points']);

        // Type 03 keeps the instruction separate from the fill-in passage.
        $postItem03 = $studio->toQuestionParserPostItem('03', [
            'prompt' => 'Điền tiểu từ phù hợp vào chỗ trống.',
            'content' => '저는 학교[에] 가요.',
            'blanks' => [['answer' => '에', 'alternative' => '']],
        ]);
        $resolved03 = $parser->resolveQuestionFromPost($postItem03, 'post_practice');
        $this->assertSame(
            ['prompt' => 'Điền tiểu từ phù hợp vào chỗ trống.', 'content' => '저는 학교[에] 가요.'],
            $parser->decodeFigmaQuestionFields($resolved03)
        );
    }

    public function test_studio_validation_matches_figma_error_rules(): void
    {
        $studio = new AdminExerciseStudioService(new QuestionParser());

        // Type 01: missing correct answer
        $v01 = $studio->validateStudioPayload('01', [
            'prompt' => 'Câu hỏi?',
            'options' => ['A', 'B', 'C', 'D'],
            'correct_index' => null,
        ]);
        $this->assertFalse($v01['valid']);
        $this->assertArrayHasKey('correct', $v01['errors']);

        $v01Quiz = $studio->validateStudioPayload('01', [
            'prompt' => 'Câu hỏi?',
            'content' => 'Nội dung câu hỏi.',
            'options' => ['A', 'B'],
            'correct_index' => null,
        ], 'quiz');
        $this->assertFalse($v01Quiz['valid']);
        $this->assertArrayHasKey('correct', $v01Quiz['errors']);

        // Type 03: no blanks
        $v03 = $studio->validateStudioPayload('03', [
            'prompt' => 'Điền từ hoặc tiểu từ vào chỗ trống.',
            'content' => 'Không có ngoặc vuông nào',
        ]);
        $this->assertFalse($v03['valid']);
        $this->assertArrayHasKey('content', $v03['errors']);

        // Type 04: missing answer for word
        $v04 = $studio->validateStudioPayload('04', [
            'prompt' => 'Dịch từ',
            'words' => [['source' => 'Gia đình', 'answer' => '']],
        ]);
        $this->assertFalse($v04['valid']);
        $this->assertStringContainsString('1 từ chưa có đáp án', $v04['toast']);

        // Type 05: only 1 token
        $v05 = $studio->validateStudioPayload('05', [
            'prompt' => 'Sắp xếp',
            'sentence' => '안녕하세요',
            'separator' => 'space',
        ]);
        $this->assertFalse($v05['valid']);
        $this->assertArrayHasKey('sentence', $v05['errors']);

        // Type 06: duplicate left value
        $v06 = $studio->validateStudioPayload('06', [
            'prompt' => 'Nối từ',
            'pairs' => [
                ['left' => '아버지', 'right' => 'Bố'],
                ['left' => '아버지', 'right' => 'Ba'],
            ],
        ]);
        $this->assertFalse($v06['valid']);
        $this->assertArrayHasKey('pair_left_1', $v06['errors']);

        // Type 07: missing image
        $v07 = $studio->validateStudioPayload('07', [
            'prompt' => 'Nối ảnh',
            'pairs' => [
                ['image' => 'uploads/a.jpg', 'right' => '버스'],
                ['image' => '', 'right' => '학교'],
            ],
        ]);
        $this->assertFalse($v07['valid']);
        $this->assertArrayHasKey('pair_image_1', $v07['errors']);

        // Type 08: group with no words
        $v08 = $studio->validateStudioPayload('08', [
            'prompt' => 'Phân loại',
            'groups' => [
                ['label' => 'Gia đình', 'words' => ['아버지']],
                ['label' => 'Nghề nghiệp', 'words' => []],
            ],
        ]);
        $this->assertFalse($v08['valid']);
        $this->assertArrayHasKey('group_words_1', $v08['errors']);

        // Type 13: missing audio
        $v13 = $studio->validateStudioPayload('13', [
            'prompt' => 'Nghe và trả lời',
            'audio' => '',
            'max_plays' => 2,
        ]);
        $this->assertFalse($v13['valid']);
        $this->assertArrayHasKey('audio', $v13['errors']);
    }

    public function test_phat_am_and_listening_preserve_duration_and_max_plays(): void
    {
        $parser = new QuestionParser();
        $studio = new AdminExerciseStudioService($parser);

        $item12 = $studio->toQuestionParserPostItem('12', [
            'prompt' => 'Đọc đoạn văn rồi trả lời câu hỏi.',
            'reading_text' => '우리 가족은 네 명이에요.',
            'require_recording' => true,
            'max_duration_seconds' => 90,
            'recording_points' => 2,
            'sub_questions' => [
                ['prompt' => '가족은 몇 명이에요?', 'mode' => 'choice', 'options' => ['세 명', '네 명', '다섯 명', '두 명'], 'correct_index' => 1, 'points' => 4],
                ['prompt' => '어떻게 학교에 가요?', 'mode' => 'fill', 'reference' => '버스로 가요.', 'points' => 4],
            ],
        ]);
        $resolved12 = $parser->resolveQuestionFromPost($item12, 'post_practice');
        $dto12 = $studio->extractStudioDataFromRow($resolved12, '12');
        $this->assertSame(90, $dto12['max_duration_seconds']);
        $this->assertSame('우리 가족은 네 명이에요.', $dto12['reading_text']);
        $this->assertSame('Đọc đoạn văn rồi trả lời câu hỏi.', $dto12['prompt']);
        $this->assertTrue($dto12['require_recording']);
        $this->assertSame(2.0, $dto12['recording_points']);
        $this->assertCount(2, $dto12['sub_questions']);
        $this->assertSame(10.0, $parser->resolveCompositeParentPoints($resolved12, (float) $item12['points']));
        $compositeItems12 = $parser->compositeItemsForRow($resolved12);
        $this->assertCount(3, $compositeItems12);
        $this->assertSame('recording', $compositeItems12[2]['answer_mode']);
        $this->assertSame(2.0, $compositeItems12[2]['points']);

        $item13 = $studio->toQuestionParserPostItem('13', [
            'prompt' => 'Nghe đoạn hội thoại.',
            'audio' => 'https://example.com/audio.mp3',
            'audio_name' => 'hoi-thoai.mp3',
            'max_plays' => 3,
            'sub_questions' => [
                ['prompt' => '민수 씨는 가족이 몇 명이에요?', 'mode' => 'fill', 'reference' => '네 명'],
            ],
        ]);
        $resolved13 = $parser->resolveQuestionFromPost($item13, 'post_practice');
        $dto13 = $studio->extractStudioDataFromRow($resolved13, '13');
        $this->assertSame(3, $dto13['max_plays']);
        $this->assertSame('hoi-thoai.mp3', $dto13['audio_name']);
        $this->assertSame('https://example.com/audio.mp3', $dto13['audio']);
        $this->assertCount(1, $dto13['sub_questions']);
    }

    public function test_composite_ox_sub_question_preserves_figma_code_and_options(): void
    {
        $parser = new QuestionParser();
        $studio = new AdminExerciseStudioService($parser);

        $item12 = $studio->toQuestionParserPostItem('12', [
            'prompt' => 'Đọc đoạn văn.',
            'reading_text' => '민수 씨는 도서관에서 책을 읽어요.',
            'require_recording' => false,
            'sub_questions' => [
                [
                    'figma_code' => 'ox',
                    'sub_data' => [
                        'prompt' => 'Chọn O hoặc X.',
                        'content' => '민수 씨는 도서관에서 책을 읽어요.',
                        'correct_index' => 0,
                    ],
                ],
            ],
        ]);

        $resolved = $parser->resolveQuestionFromPost($item12, 'post_practice');
        $dto = $studio->extractStudioDataFromRow($resolved, '12');

        $this->assertCount(1, $dto['sub_questions']);
        $this->assertSame('ox', $dto['sub_questions'][0]['figma_code']);
        $this->assertSame(['O', 'X'], $dto['sub_questions'][0]['options']);
        $this->assertSame(0, $dto['sub_questions'][0]['correct_index']);
    }

    public function test_ox_allows_optional_content_and_composite_sub_questions_strip_raw_html(): void
    {
        $parser = new QuestionParser();
        $studio = new AdminExerciseStudioService($parser);

        // 1. OX allows saving with only prompt (empty content) and does not duplicate prompt into content on re-edit
        $oxPayload = [
            'prompt' => '민수 씨는 매일 버스로 학교에 가요.',
            'content' => '',
            'correct_index' => 0,
            'explanation' => '',
        ];
        $oxValidation = $studio->validateStudioPayload('ox', $oxPayload);
        $this->assertTrue($oxValidation['valid']);

        $oxResolved = $parser->resolveQuestionFromPost($studio->toQuestionParserPostItem('ox', $oxPayload), 'post_practice');
        $oxExtracted = $studio->extractStudioDataFromRow($oxResolved, 'ox');
        $this->assertSame('민수 씨는 매일 버스로 학교에 가요.', $oxExtracted['prompt']);
        $this->assertSame('', $oxExtracted['content']);

        // 2. Composite sub-questions with HTML choice_question (01 with prompt+content, 08 category sort) extract clean plain text
        $item12 = $studio->toQuestionParserPostItem('12', [
            'prompt' => 'Đọc đoạn văn.',
            'reading_text' => 'Đoạn văn mẫu.',
            'require_recording' => false,
            'sub_questions' => [
                [
                    'figma_code' => '01',
                    'sub_data' => [
                        'prompt' => 'HHJHJ',
                        'content' => 'CD SVD',
                        'options' => ['A1', 'B1'],
                        'correct_index' => 0,
                    ],
                ],
                [
                    'figma_code' => '08',
                    'sub_data' => [
                        'prompt' => 'DFVC',
                        'groups' => [
                            ['label' => 'VREVRE', 'words' => ['VÉV', 'RF']],
                            ['label' => 'RẾKM', 'words' => ['EWR']],
                        ],
                    ],
                ],
            ],
        ]);

        $resolved12 = $parser->resolveQuestionFromPost($item12, 'post_practice');
        $dto12 = $studio->extractStudioDataFromRow($resolved12, '12');

        $this->assertCount(2, $dto12['sub_questions']);
        $this->assertSame('HHJHJ · CD SVD', $dto12['sub_questions'][0]['prompt']);
        $this->assertSame('DFVC', $dto12['sub_questions'][1]['prompt']);
        $this->assertStringNotContainsString('<p>', $dto12['sub_questions'][0]['prompt']);
        $this->assertStringNotContainsString('<p>', $dto12['sub_questions'][1]['prompt']);
    }
}
