USE mindnest;

START TRANSACTION;

-- Real source links are included below.
-- Descriptions and AI summaries are paraphrased seed copy based on the linked source pages.
-- Comments are sample community comments written for seeding this app and are not scraped from the source sites.

-- 1. NIMH - Caring for Your Mental Health
INSERT INTO content (
    title,
    description,
    type,
    source_url,
    category,
    created_at,
    image_url,
    ai_summary,
    ai_takeaways_json,
    ai_summary_updated_at,
    upvotes,
    downvotes
) VALUES (
    'Caring for Your Mental Health',
    'A practical NIMH guide to self-care basics like movement, sleep, gratitude, healthy routines and knowing when to ask for help.',
    'Article',
    'https://www.nimh.nih.gov/health/topics/caring-for-your-mental-health',
    'Self-care',
    '2026-04-17 08:15:00',
    NULL,
    'This NIMH guide frames self-care as small, repeatable habits that support mental wellbeing. It highlights sleep, movement, regular meals, calming activities and early help-seeking when symptoms begin to interfere with daily life.',
    JSON_ARRAY(
        'Build a simple self-care routine around sleep, movement and meals.',
        'Use calming activities like breathing, music or time outside to lower stress.',
        'Seek professional support when symptoms last or disrupt day-to-day functioning.'
    ),
    '2026-04-17 08:15:00',
    92,
    4
);
SET @content_id = LAST_INSERT_ID();
INSERT INTO comments (
    content_id,
    user_id,
    text,
    created_at,
    upvotes,
    sentiment_label,
    sentiment_score,
    moderation_status,
    moderated_at
) VALUES
(@content_id, 3, 'I like that this makes self-care feel doable instead of turning it into a huge checklist.', '2026-04-17 08:42:00', 7, 'positive', 0.86, 'approved', '2026-04-17 08:42:00'),
(@content_id, 2, 'The reminder about getting help early is probably the most useful part here.', '2026-04-17 09:03:00', 5, 'positive', 0.71, 'approved', '2026-04-17 09:03:00');

-- 2. NIMH - My Mental Health: Do I Need Help?
INSERT INTO content (
    title,
    description,
    type,
    source_url,
    category,
    created_at,
    image_url,
    ai_summary,
    ai_takeaways_json,
    ai_summary_updated_at,
    upvotes,
    downvotes
) VALUES (
    'My Mental Health: Do I Need Help?',
    'An NIMH resource that helps readers notice warning signs, understand treatment options and decide when to reach out for support.',
    'Article',
    'https://www.nimh.nih.gov/health/publications/my-mental-health-do-i-need-help',
    'Support',
    '2026-04-17 09:05:00',
    NULL,
    'This NIMH resource helps people distinguish short-term stress from signs that may need professional care. It points readers toward treatment options and encourages talking to a provider when symptoms become harder to manage alone.',
    JSON_ARRAY(
        'Notice when mood, sleep, appetite or focus changes start affecting daily life.',
        'Learning about therapy and medication can make asking for help feel less overwhelming.',
        'Support is worth seeking before things reach a crisis point.'
    ),
    '2026-04-17 09:05:00',
    74,
    3
);
SET @content_id = LAST_INSERT_ID();
INSERT INTO comments (
    content_id,
    user_id,
    text,
    created_at,
    upvotes,
    sentiment_label,
    sentiment_score,
    moderation_status,
    moderated_at
) VALUES
(@content_id, 6, 'This would have helped me earlier because it explains the difference between feeling off and needing support.', '2026-04-17 09:24:00', 6, 'positive', 0.79, 'approved', '2026-04-17 09:24:00'),
(@content_id, 1, 'Good page to keep around for anyone who struggles with the question of when to reach out.', '2026-04-17 09:41:00', 4, 'positive', 0.64, 'approved', '2026-04-17 09:41:00');

-- 3. NHS - Tackling your worries
INSERT INTO content (
    title,
    description,
    type,
    source_url,
    category,
    created_at,
    image_url,
    ai_summary,
    ai_takeaways_json,
    ai_summary_updated_at,
    upvotes,
    downvotes
) VALUES (
    'Tackling your worries',
    'The NHS Every Mind Matters guide walks through worry time, writing concerns down and separating solvable problems from background anxiety.',
    'Article',
    'https://www.nhs.uk/every-mind-matters/mental-wellbeing-tips/self-help-cbt-techniques/tackling-your-worries/',
    'Anxiety',
    '2026-04-16 18:40:00',
    NULL,
    'This NHS self-help page uses CBT-style strategies to stop worry from taking over the whole day. It suggests writing worries down, scheduling worry time and using a simple decision tree to focus on what can actually be acted on.',
    JSON_ARRAY(
        'Write worries down so they stop circling in your head.',
        'Use a short daily worry window instead of worrying all day.',
        'Separate controllable problems from thoughts you cannot solve right now.'
    ),
    '2026-04-16 18:40:00',
    88,
    5
);
SET @content_id = LAST_INSERT_ID();
INSERT INTO comments (
    content_id,
    user_id,
    text,
    created_at,
    upvotes,
    sentiment_label,
    sentiment_score,
    moderation_status,
    moderated_at
) VALUES
(@content_id, 4, 'Scheduling worry time sounded odd at first, but it actually helps me stop spiraling at night.', '2026-04-16 19:02:00', 9, 'positive', 0.88, 'approved', '2026-04-16 19:02:00'),
(@content_id, 3, 'The worry tree part is useful when I cannot tell if I need a plan or just need to let the thought pass.', '2026-04-16 19:18:00', 6, 'positive', 0.74, 'approved', '2026-04-16 19:18:00');

-- 4. NHS - Staying on top of things
INSERT INTO content (
    title,
    description,
    type,
    source_url,
    category,
    created_at,
    image_url,
    ai_summary,
    ai_takeaways_json,
    ai_summary_updated_at,
    upvotes,
    downvotes
) VALUES (
    'Staying on top of things',
    'An NHS guide to spotting early warning signs, checking in with yourself and building a routine that protects mental wellbeing over time.',
    'Article',
    'https://www.nhs.uk/every-mind-matters/mental-wellbeing-tips/self-help-cbt-techniques/staying-on-top-of-things/',
    'Stress',
    '2026-04-15 11:20:00',
    NULL,
    'This NHS page focuses on maintaining progress once things start to feel more stable. It encourages regular check-ins, noticing stress triggers early and making a personal wellbeing routine that is easy to revisit when life gets busy.',
    JSON_ARRAY(
        'Track early warning signs before stress builds up too far.',
        'Schedule regular mental health check-ins instead of waiting for a crash.',
        'Keep a repeatable routine with techniques that already work for you.'
    ),
    '2026-04-15 11:20:00',
    66,
    2
);
SET @content_id = LAST_INSERT_ID();
INSERT INTO comments (
    content_id,
    user_id,
    text,
    created_at,
    upvotes,
    sentiment_label,
    sentiment_score,
    moderation_status,
    moderated_at
) VALUES
(@content_id, 2, 'The check-in idea is simple but helpful. I usually only notice stress after I am already overloaded.', '2026-04-15 11:47:00', 5, 'positive', 0.72, 'approved', '2026-04-15 11:47:00'),
(@content_id, 6, 'This feels like a good follow-up read after the worry and to-do list pages.', '2026-04-15 12:01:00', 3, 'neutral', 0.22, 'approved', '2026-04-15 12:01:00');

-- 5. NHS - Tackling your to-do list
INSERT INTO content (
    title,
    description,
    type,
    source_url,
    category,
    created_at,
    image_url,
    ai_summary,
    ai_takeaways_json,
    ai_summary_updated_at,
    upvotes,
    downvotes
) VALUES (
    'Tackling your to-do list',
    'An NHS Every Mind Matters page with simple ways to break tasks down, reduce avoidance and make progress when motivation is low.',
    'Article',
    'https://www.nhs.uk/every-mind-matters/mental-wellbeing-tips/self-help-cbt-techniques/tackling-your-to-do-list/',
    'Productivity',
    '2026-04-15 09:45:00',
    NULL,
    'This NHS guide uses CBT-style problem solving to make overwhelming tasks feel smaller. It suggests breaking jobs down, planning rewards and focusing on the first manageable action instead of the whole unfinished list.',
    JSON_ARRAY(
        'Shrink big tasks into one clear first step.',
        'Use structure and rewards to reduce avoidance.',
        'Progress matters more than waiting to feel perfectly motivated.'
    ),
    '2026-04-15 09:45:00',
    95,
    6
);
SET @content_id = LAST_INSERT_ID();
INSERT INTO comments (
    content_id,
    user_id,
    text,
    created_at,
    upvotes,
    sentiment_label,
    sentiment_score,
    moderation_status,
    moderated_at
) VALUES
(@content_id, 3, 'Breaking the task down instead of staring at the whole list is exactly what I needed.', '2026-04-15 10:02:00', 8, 'positive', 0.83, 'approved', '2026-04-15 10:02:00'),
(@content_id, 1, 'The reward idea is small, but it helps turn boring tasks into something I actually start.', '2026-04-15 10:18:00', 4, 'positive', 0.67, 'approved', '2026-04-15 10:18:00');

-- 6. NHS - How to talk about your mental health
INSERT INTO content (
    title,
    description,
    type,
    source_url,
    category,
    created_at,
    image_url,
    ai_summary,
    ai_takeaways_json,
    ai_summary_updated_at,
    upvotes,
    downvotes
) VALUES (
    'How to talk about your mental health',
    'An NHS guide to opening up, choosing who to talk to, and asking for support in a way that feels realistic and safer.',
    'Article',
    'https://www.nhs.uk/every-mind-matters/mental-wellbeing-tips/how-to-talk-about-your-mental-health/',
    'Communication',
    '2026-04-14 16:10:00',
    NULL,
    'This NHS page helps readers prepare for difficult conversations about how they are feeling. It focuses on choosing a trusted person, being honest about what support you need and remembering that not everyone will know how to respond perfectly the first time.',
    JSON_ARRAY(
        'Think ahead about who feels safest to talk to first.',
        'Be specific about what kind of help or response would be useful.',
        'If one conversation goes badly, that does not mean support is unavailable.'
    ),
    '2026-04-14 16:10:00',
    58,
    2
);
SET @content_id = LAST_INSERT_ID();
INSERT INTO comments (
    content_id,
    user_id,
    text,
    created_at,
    upvotes,
    sentiment_label,
    sentiment_score,
    moderation_status,
    moderated_at
) VALUES
(@content_id, 6, 'I appreciate that this is honest about some people not knowing how to respond well.', '2026-04-14 16:34:00', 5, 'positive', 0.76, 'approved', '2026-04-14 16:34:00'),
(@content_id, 4, 'Helpful reminder that asking for support can be specific and does not have to be a huge speech.', '2026-04-14 16:48:00', 6, 'positive', 0.81, 'approved', '2026-04-14 16:48:00');

-- 7. NHS - Fall asleep faster and sleep better
INSERT INTO content (
    title,
    description,
    type,
    source_url,
    category,
    created_at,
    image_url,
    ai_summary,
    ai_takeaways_json,
    ai_summary_updated_at,
    upvotes,
    downvotes
) VALUES (
    'Fall asleep faster and sleep better',
    'A practical NHS sleep guide covering routines, reducing late-night rumination and shaping habits that support better rest.',
    'Article',
    'https://www.nhs.uk/every-mind-matters/coronavirus/how-to-fall-asleep-faster-and-sleep-better/',
    'Sleep',
    '2026-04-14 08:50:00',
    NULL,
    'This NHS guide focuses on sleep hygiene that is realistic to use in everyday life. It suggests consistent timing, winding down before bed and moving worries or to-do lists out of your head before you try to sleep.',
    JSON_ARRAY(
        'Keep your sleep and wake times steady when possible.',
        'Use a pre-bed wind-down instead of carrying the whole day into bed.',
        'Externalize racing thoughts with notes or next-day planning.'
    ),
    '2026-04-14 08:50:00',
    111,
    5
);
SET @content_id = LAST_INSERT_ID();
INSERT INTO comments (
    content_id,
    user_id,
    text,
    created_at,
    upvotes,
    sentiment_label,
    sentiment_score,
    moderation_status,
    moderated_at
) VALUES
(@content_id, 3, 'Making a short list for tomorrow before bed really does stop the mental replay loop for me.', '2026-04-14 09:12:00', 10, 'positive', 0.87, 'approved', '2026-04-14 09:12:00'),
(@content_id, 2, 'This is more practical than most sleep advice pages I have read.', '2026-04-14 09:25:00', 4, 'positive', 0.69, 'approved', '2026-04-14 09:25:00');

-- 8. Mind - Anxiety self-care
INSERT INTO content (
    title,
    description,
    type,
    source_url,
    category,
    created_at,
    image_url,
    ai_summary,
    ai_takeaways_json,
    ai_summary_updated_at,
    upvotes,
    downvotes
) VALUES (
    'Anxiety self-care',
    'Mind offers a broad self-care page on anxiety, including talking to someone, noticing patterns, mindfulness and other coping tools.',
    'Article',
    'https://www.mind.org.uk/information-support/types-of-mental-health-problems/anxiety-and-panic-attacks/self-care',
    'Anxiety',
    '2026-04-13 18:30:00',
    NULL,
    'Mind''s anxiety self-care page gathers everyday strategies that can lower pressure when anxiety feels persistent. It includes talking to trusted people, tracking triggers, exploring peer support and being selective about which coping methods genuinely help.',
    JSON_ARRAY(
        'Use notes or a diary to spot triggers and early signs of panic or anxiety.',
        'Talking to someone supportive can reduce pressure even before you solve the problem.',
        'Experiment with coping tools and keep the ones that actually help you feel steadier.'
    ),
    '2026-04-13 18:30:00',
    84,
    4
);
SET @content_id = LAST_INSERT_ID();
INSERT INTO comments (
    content_id,
    user_id,
    text,
    created_at,
    upvotes,
    sentiment_label,
    sentiment_score,
    moderation_status,
    moderated_at
) VALUES
(@content_id, 6, 'The part about trying different tools instead of forcing one method to work was really reassuring.', '2026-04-13 18:54:00', 7, 'positive', 0.82, 'approved', '2026-04-13 18:54:00'),
(@content_id, 1, 'Keeping a trigger diary helped me notice how much caffeine was making things worse.', '2026-04-13 19:08:00', 5, 'positive', 0.73, 'approved', '2026-04-13 19:08:00');

-- 9. Mind - Tips to improve your sleep
INSERT INTO content (
    title,
    description,
    type,
    source_url,
    category,
    created_at,
    image_url,
    ai_summary,
    ai_takeaways_json,
    ai_summary_updated_at,
    upvotes,
    downvotes
) VALUES (
    'Tips to improve your sleep',
    'Mind shares practical sleep advice around screens, food, movement, calming support tools and what to do when you are awake at night.',
    'Article',
    'https://www.mind.org.uk/information-support/types-of-mental-health-problems/sleep-problems/tips-to-improve-your-sleep/',
    'Sleep',
    '2026-04-13 08:05:00',
    NULL,
    'This Mind guide focuses on everyday choices that can make sleep problems worse or better. It covers screen habits, timing of meals and exercise, and finding support if sleep issues are tied to mental health struggles.',
    JSON_ARRAY(
        'Reduce stimulating screen use close to bedtime.',
        'Pay attention to food, caffeine and activity timing when sleep is disrupted.',
        'If sleep problems connect to anxiety or mood, treat both issues together.'
    ),
    '2026-04-13 08:05:00',
    77,
    3
);
SET @content_id = LAST_INSERT_ID();
INSERT INTO comments (
    content_id,
    user_id,
    text,
    created_at,
    upvotes,
    sentiment_label,
    sentiment_score,
    moderation_status,
    moderated_at
) VALUES
(@content_id, 3, 'Cutting late-night screen time is annoying but it honestly helps more than I expected.', '2026-04-13 08:28:00', 6, 'positive', 0.76, 'approved', '2026-04-13 08:28:00'),
(@content_id, 2, 'I like that this also mentions getting support at night when your thoughts are loud.', '2026-04-13 08:44:00', 4, 'positive', 0.66, 'approved', '2026-04-13 08:44:00');

-- 10. Mayo Clinic - Coping with anxiety: Can diet make a difference?
INSERT INTO content (
    title,
    description,
    type,
    source_url,
    category,
    created_at,
    image_url,
    ai_summary,
    ai_takeaways_json,
    ai_summary_updated_at,
    upvotes,
    downvotes
) VALUES (
    'Coping with anxiety: Can diet make a difference?',
    'Mayo Clinic reviews how protein, complex carbohydrates, hydration and caffeine habits can influence anxiety symptoms and daily steadiness.',
    'Article',
    'https://www.mayoclinic.org/diseases-conditions/generalized-anxiety-disorder/expert-answers/coping-with-anxiety/faq-20057987',
    'Anxiety',
    '2026-04-12 14:00:00',
    NULL,
    'This Mayo Clinic article looks at how food and hydration can shape energy, mood and anxiety symptoms. It does not frame diet as a cure, but as one practical lever that can reduce avoidable stress on the body.',
    JSON_ARRAY(
        'Protein, steady meals and hydration can support more stable energy through the day.',
        'Complex carbohydrates may feel steadier than highly sugary options for some people.',
        'Caffeine and dehydration can make anxiety symptoms feel louder.'
    ),
    '2026-04-12 14:00:00',
    63,
    4
);
SET @content_id = LAST_INSERT_ID();
INSERT INTO comments (
    content_id,
    user_id,
    text,
    created_at,
    upvotes,
    sentiment_label,
    sentiment_score,
    moderation_status,
    moderated_at
) VALUES
(@content_id, 6, 'This is a good reminder that basic things like water and breakfast can affect anxiety more than we admit.', '2026-04-12 14:21:00', 5, 'positive', 0.72, 'approved', '2026-04-12 14:21:00'),
(@content_id, 4, 'Reducing caffeine helped me more than any productivity hack ever did.', '2026-04-12 14:37:00', 7, 'positive', 0.84, 'approved', '2026-04-12 14:37:00');

-- 11. Mayo Clinic News Network - Mayo Mindfulness: Tips to tame stress
INSERT INTO content (
    title,
    description,
    type,
    source_url,
    category,
    created_at,
    image_url,
    ai_summary,
    ai_takeaways_json,
    ai_summary_updated_at,
    upvotes,
    downvotes
) VALUES (
    'Mayo Mindfulness: Tips to tame stress',
    'Mayo Clinic shares a self-care oriented stress guide built around mindfulness, nutrition, movement and knowing when extra support is needed.',
    'Article',
    'https://newsnetwork.mayoclinic.org/discussion/mayo-mindfulness-tips-to-tame-stress/',
    'Mindfulness',
    '2026-04-11 17:20:00',
    NULL,
    'This Mayo Clinic stress guide combines mindfulness with basic self-care practices that reduce overload over time. It encourages readers to use calming routines early and reach for therapy or counseling if self-care stops being enough.',
    JSON_ARRAY(
        'Use mindfulness as one part of a broader stress routine, not the only tool.',
        'Healthy meals, movement and rest all support lower stress reactivity.',
        'If stress keeps disrupting life, it is worth adding professional support.'
    ),
    '2026-04-11 17:20:00',
    71,
    2
);
SET @content_id = LAST_INSERT_ID();
INSERT INTO comments (
    content_id,
    user_id,
    text,
    created_at,
    upvotes,
    sentiment_label,
    sentiment_score,
    moderation_status,
    moderated_at
) VALUES
(@content_id, 1, 'I like the balance here. It is not just meditate and hope for the best.', '2026-04-11 17:46:00', 6, 'positive', 0.78, 'approved', '2026-04-11 17:46:00'),
(@content_id, 3, 'The point about adding counseling when self-care stops being enough feels important.', '2026-04-11 18:02:00', 4, 'positive', 0.69, 'approved', '2026-04-11 18:02:00');

-- 12. Mayo Clinic News Network - Building resilience to tame anxiety
INSERT INTO content (
    title,
    description,
    type,
    source_url,
    category,
    created_at,
    image_url,
    ai_summary,
    ai_takeaways_json,
    ai_summary_updated_at,
    upvotes,
    downvotes
) VALUES (
    'Mayo Clinic Q and A: Building resilience to tame anxiety',
    'A Mayo Clinic piece on resilience habits, routines, knowledge, journaling and practical self-care during anxious periods.',
    'Article',
    'https://newsnetwork.mayoclinic.org/discussion/mayo-clinic-q-and-a-building-resilience-to-tame-anxiety/',
    'Resilience',
    '2026-04-10 10:00:00',
    NULL,
    'This Mayo Clinic Q and A focuses on resilience as something built through routines, perspective and supportive habits. It highlights learning about what is stressing you, keeping structure and using writing or reflection to process uncertainty.',
    JSON_ARRAY(
        'Reliable routines can make anxious periods feel more manageable.',
        'Learning more about a feared situation can reduce uncertainty-driven stress.',
        'Journaling can help organize thoughts instead of letting them pile up.'
    ),
    '2026-04-10 10:00:00',
    67,
    3
);
SET @content_id = LAST_INSERT_ID();
INSERT INTO comments (
    content_id,
    user_id,
    text,
    created_at,
    upvotes,
    sentiment_label,
    sentiment_score,
    moderation_status,
    moderated_at
) VALUES
(@content_id, 2, 'Routine really is underrated when everything feels uncertain.', '2026-04-10 10:19:00', 5, 'positive', 0.74, 'approved', '2026-04-10 10:19:00'),
(@content_id, 6, 'The journaling part makes this feel practical instead of abstract.', '2026-04-10 10:33:00', 3, 'positive', 0.61, 'approved', '2026-04-10 10:33:00');

-- 13. TED - Inside the mind of a master procrastinator
INSERT INTO content (
    title,
    description,
    type,
    source_url,
    category,
    created_at,
    image_url,
    ai_summary,
    ai_takeaways_json,
    ai_summary_updated_at,
    upvotes,
    downvotes
) VALUES (
    'Inside the mind of a master procrastinator',
    'Tim Urban turns procrastination into a memorable story about avoidance, deadlines and the urgency that finally forces action.',
    'Video',
    'https://www.ted.com/talks/tim_urban_inside_the_mind_of_a_master_procrastinator',
    'Productivity',
    '2026-04-09 21:00:00',
    NULL,
    'Tim Urban uses humor to explain why procrastination can feel irrational and strangely familiar at the same time. The talk makes avoidance visible and pushes viewers to think about what they keep delaying before time pressure becomes the only motivator left.',
    JSON_ARRAY(
        'Procrastination often survives until consequences become unavoidable.',
        'Humor can make patterns of avoidance easier to recognize honestly.',
        'Long-term goals need attention before panic becomes the only driver.'
    ),
    '2026-04-09 21:00:00',
    140,
    8
);
SET @content_id = LAST_INSERT_ID();
INSERT INTO comments (
    content_id,
    user_id,
    text,
    created_at,
    upvotes,
    sentiment_label,
    sentiment_score,
    moderation_status,
    moderated_at
) VALUES
(@content_id, 3, 'The panic monster idea is funny, but it is also painfully accurate.', '2026-04-09 21:24:00', 12, 'positive', 0.88, 'approved', '2026-04-09 21:24:00'),
(@content_id, 4, 'This is one of the few productivity talks that actually feels honest about avoidance.', '2026-04-09 21:38:00', 8, 'positive', 0.82, 'approved', '2026-04-09 21:38:00');

-- 14. TED - All it takes is 10 mindful minutes
INSERT INTO content (
    title,
    description,
    type,
    source_url,
    category,
    created_at,
    image_url,
    ai_summary,
    ai_takeaways_json,
    ai_summary_updated_at,
    upvotes,
    downvotes
) VALUES (
    'All it takes is 10 mindful minutes',
    'Andy Puddicombe makes mindfulness approachable by focusing on ten quiet minutes of attention and presence each day.',
    'Video',
    'https://www.ted.com/talks/andy_puddicombe_all_it_takes_is_10_mindful_minutes',
    'Mindfulness',
    '2026-04-08 19:10:00',
    NULL,
    'Andy Puddicombe presents mindfulness as a short daily reset rather than a complicated ritual. The talk invites people to pause, notice the present moment and give the mind a little space instead of staying in constant mental motion.',
    JSON_ARRAY(
        'Mindfulness can be simple and short instead of elaborate.',
        'A brief daily pause can refresh attention and reduce mental noise.',
        'The goal is not to empty the mind perfectly, but to relate to it differently.'
    ),
    '2026-04-08 19:10:00',
    121,
    6
);
SET @content_id = LAST_INSERT_ID();
INSERT INTO comments (
    content_id,
    user_id,
    text,
    created_at,
    upvotes,
    sentiment_label,
    sentiment_score,
    moderation_status,
    moderated_at
) VALUES
(@content_id, 6, 'Ten minutes feels realistic, which makes this much easier to actually try.', '2026-04-08 19:34:00', 9, 'positive', 0.84, 'approved', '2026-04-08 19:34:00'),
(@content_id, 1, 'I appreciate that this does not make mindfulness sound mystical or inaccessible.', '2026-04-08 19:49:00', 7, 'positive', 0.79, 'approved', '2026-04-08 19:49:00');

-- 15. TED - The happy secret to better work
INSERT INTO content (
    title,
    description,
    type,
    source_url,
    category,
    created_at,
    image_url,
    ai_summary,
    ai_takeaways_json,
    ai_summary_updated_at,
    upvotes,
    downvotes
) VALUES (
    'The happy secret to better work',
    'Shawn Achor argues that happiness is not just an outcome of success and may actually support better work and performance.',
    'Video',
    'https://www.ted.com/talks/shawn_achor_the_happy_secret_to_better_work',
    'Happiness',
    '2026-04-07 15:00:00',
    NULL,
    'Shawn Achor flips the usual success formula by suggesting that positive emotional habits can improve productivity and performance. The talk emphasizes small mindset shifts that make work feel more energized and sustainable.',
    JSON_ARRAY(
        'Happiness can support performance instead of only following it.',
        'Small positive habits can change how work feels day to day.',
        'Energy and perspective often shape productivity as much as pressure does.'
    ),
    '2026-04-07 15:00:00',
    109,
    7
);
SET @content_id = LAST_INSERT_ID();
INSERT INTO comments (
    content_id,
    user_id,
    text,
    created_at,
    upvotes,
    sentiment_label,
    sentiment_score,
    moderation_status,
    moderated_at
) VALUES
(@content_id, 3, 'This one always reminds me that burnout is not the same thing as being productive.', '2026-04-07 15:21:00', 8, 'positive', 0.83, 'approved', '2026-04-07 15:21:00'),
(@content_id, 2, 'Good reset if you are stuck in the mindset of I will rest once everything is finished.', '2026-04-07 15:37:00', 6, 'positive', 0.77, 'approved', '2026-04-07 15:37:00');

-- 16. TED - How to make stress your friend
INSERT INTO content (
    title,
    description,
    type,
    source_url,
    category,
    created_at,
    image_url,
    ai_summary,
    ai_takeaways_json,
    ai_summary_updated_at,
    upvotes,
    downvotes
) VALUES (
    'How to make stress your friend',
    'Kelly McGonigal reframes stress as something that can be approached differently, especially when connection and meaning are involved.',
    'Video',
    'https://www.ted.com/talks/kelly_mcgonigal_how_to_make_stress_your_friend',
    'Stress',
    '2026-04-06 13:30:00',
    NULL,
    'Kelly McGonigal challenges the belief that stress is always harmful in the same way. The talk encourages a more flexible response to stress and highlights social connection as an important part of recovery and resilience.',
    JSON_ARRAY(
        'Beliefs about stress can shape how overwhelming it feels.',
        'Reaching out to others is a real stress response tool, not a weakness.',
        'Stress can sometimes be redirected toward purpose instead of only fear.'
    ),
    '2026-04-06 13:30:00',
    116,
    6
);
SET @content_id = LAST_INSERT_ID();
INSERT INTO comments (
    content_id,
    user_id,
    text,
    created_at,
    upvotes,
    sentiment_label,
    sentiment_score,
    moderation_status,
    moderated_at
) VALUES
(@content_id, 4, 'The idea that support-seeking is part of the stress response really stayed with me.', '2026-04-06 13:55:00', 9, 'positive', 0.85, 'approved', '2026-04-06 13:55:00'),
(@content_id, 6, 'This does not make stress disappear, but it does make it feel less like immediate failure.', '2026-04-06 14:09:00', 7, 'positive', 0.74, 'approved', '2026-04-06 14:09:00');

COMMIT;
