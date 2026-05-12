<?php

namespace App\Controller;

use App\Entity\Comment;
use App\Entity\Content;
use App\Form\CommentType;
use App\Form\ContentType;
use App\Repository\CommentRepository;
use App\Repository\ContentRepository;
use App\Repository\UserRepository;
use App\Service\ContentAiService;
use App\Service\ContentEmbedService;
use App\Service\ContentRecommendationService;
use App\Service\SelfHelpDiscoveryService;
use App\Service\YouTubeMetadataService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

final class ContentController extends AbstractController
{
    #[Route('/frontoffice/content', name: 'front_content_index', methods: ['GET'])]
    public function frontIndex(
        ContentRepository $contentRepository,
        CommentRepository $commentRepository,
        ContentRecommendationService $recommendationService,
        Request $request
    ): Response
    {
        if ($guard = $this->requireFrontUser($request)) {
            return $guard;
        }

        $currentUserId = (int) $request->getSession()->get('user_id');
        $this->releaseReadOnlySession($request);
        $allContents = $contentRepository->findBy([], ['createdAt' => 'DESC', 'id' => 'DESC']);
        $type = (string) $request->query->get('type', 'All');
        $category = (string) $request->query->get('category', 'All');
        $query = trim((string) $request->query->get('q', ''));
        $sort = $this->resolveCatalogSort((string) $request->query->get('sort', $query !== '' ? 'relevance' : 'latest'), $query);
        $page = max(1, $request->query->getInt('page', 1));

        /** @var Content[] $matchedContents */
        $matchedContents = $contentRepository
            ->createCatalogQueryBuilder($query, $type, $category, $sort)
            ->getQuery()
            ->getResult();
        $pageSize = 10;
        $totalCount = count($matchedContents);
        $pageCount = max(1, (int) ceil($totalCount / $pageSize));
        $page = min($page, $pageCount);
        $contents = array_slice($matchedContents, ($page - 1) * $pageSize, $pageSize);
        $featuredContents = $this->buildFeaturedContents($allContents);
        $categories = $contentRepository->findDistinctCategories();

        $recommendedContents = $currentUserId > 0
            ? $recommendationService->recommendForUser($currentUserId, $allContents, $commentRepository->findAll(), null, 10)
            : [];

        $shownCount = min($totalCount, $page * $pageSize);

        if ($request->isXmlHttpRequest()) {
            return new JsonResponse([
                'feedHtml' => $this->renderView('front_office/content/_feed_list.html.twig', [
                    'contents' => $contents,
                ]),
                'itemsHtml' => $this->renderView('front_office/content/_feed_items.html.twig', [
                    'contents' => $contents,
                ]),
                'visibleCount' => $totalCount,
                'shownCount' => $shownCount,
                'hasNextPage' => $page < $pageCount,
                'nextPage' => $page < $pageCount ? $page + 1 : null,
            ]);
        }

        return $this->render('front_office/content/index.html.twig', [
            'contents' => $contents,
            'featuredContents' => $featuredContents,
            'recommendedContents' => $recommendedContents,
            'categories' => $categories,
            'filters' => [
                'type' => $type,
                'category' => $category,
                'sort' => $sort,
                'q' => $query,
            ],
            'feedMeta' => [
                'totalCount' => $totalCount,
                'shownCount' => $shownCount,
                'hasNextPage' => $page < $pageCount,
                'nextPage' => $page < $pageCount ? $page + 1 : null,
            ],
        ]);
    }

    #[Route('/frontoffice/content/{id<\d+>}', name: 'front_content_show', methods: ['GET'])]
    public function frontShow(
        Content $content,
        CommentRepository $commentRepository,
        ContentRepository $contentRepository,
        ContentRecommendationService $recommendationService,
        ContentAiService $contentAiService,
        ContentEmbedService $contentEmbedService,
        UserRepository $users,
        EntityManagerInterface $entityManager,
        Request $request
    ): Response
    {
        if ($guard = $this->requireFrontUser($request)) {
            return $guard;
        }

        $currentUserId = (int) $request->getSession()->get('user_id');
        $this->releaseReadOnlySession($request);
        $insightsChanged = $contentAiService->ensureContentInsights($content, false);
        $comments = array_values(array_filter(
            $commentRepository->findBy(['content' => $content], ['createdAt' => 'DESC', 'id' => 'DESC']),
            static fn (\App\Entity\Comment $comment): bool => $comment->isVisibleOnFront(),
        ));
        $commentSort = (string) $request->query->get('comments', 'newest');
        if ($commentSort === 'top') {
            usort($comments, static fn (\App\Entity\Comment $a, \App\Entity\Comment $b): int => $b->getScore() <=> $a->getScore());
        } elseif ($commentSort === 'oldest') {
            usort($comments, static fn (\App\Entity\Comment $a, \App\Entity\Comment $b): int => ($a->getCreatedAt()?->getTimestamp() ?? 0) <=> ($b->getCreatedAt()?->getTimestamp() ?? 0));
        }

        $authorIds = [];
        foreach ($comments as $comment) {
            $authorId = $comment->getUserId();
            if ($authorId !== null) {
                $authorIds[] = $authorId;
            }
        }

        $authorMap = [];
        $authorIds = array_values(array_unique($authorIds));
        if ($authorIds !== []) {
            foreach ($users->findBy(['id' => $authorIds]) as $user) {
                $authorMap[$user->getId()] = $user->getName();
            }
        }

        $allContents = $contentRepository->findBy([], ['createdAt' => 'DESC', 'id' => 'DESC']);
        $relatedContents = $contentAiService->findRelatedContents($content, $allContents, 4);

        $comment = new \App\Entity\Comment();
        $commentForm = $this->createForm(CommentType::class, $comment, [
            'action' => $this->generateUrl('front_comment_add', ['id' => $content->getId()]),
            'method' => 'POST',
        ]);

        $recommendedContents = $currentUserId > 0
            ? $recommendationService->recommendForUser($currentUserId, $allContents, $commentRepository->findAll(), $content, 10)
            : [];

        if ($insightsChanged) {
            $entityManager->flush();
        }

        return $this->render('front_office/content/show.html.twig', [
            'content' => $content,
            'comments' => $comments,
            'commentUserNames' => $authorMap,
            'commentForm' => $commentForm->createView(),
            'relatedContents' => $relatedContents,
            'recommendedContents' => $recommendedContents,
            'commentSort' => $commentSort,
            'contentEmbed' => $contentEmbedService->buildEmbed($content->getSourceUrl()),
        ]);
    }

    #[Route('/backoffice/content', name: 'back_content_index', methods: ['GET'])]
    public function backIndex(
        ContentRepository $contentRepository,
        Request $request,
        CsrfTokenManagerInterface $csrfTokenManager
    ): Response
    {
        if ($guard = $this->requireAdmin($request)) {
            return $guard;
        }

        $allContents = $contentRepository->findBy([], ['createdAt' => 'DESC', 'id' => 'DESC']);
        $type = (string) $request->query->get('type', 'All');
        $query = trim((string) $request->query->get('q', ''));
        $category = (string) $request->query->get('category', 'All');
        $sort = $this->resolveCatalogSort((string) $request->query->get('sort', $query !== '' ? 'relevance' : 'latest'), $query);

        /** @var Content[] $contents */
        $contents = $contentRepository
            ->createCatalogQueryBuilder($query, $type, $category, $sort, true)
            ->setMaxResults(250)
            ->getQuery()
            ->getResult();

        $previewId = (int) $request->query->get('preview', 0);
        $selectedContent = $contents[0] ?? null;
        if ($previewId > 0) {
            foreach ($contents as $candidate) {
                if ($candidate->getId() === $previewId) {
                    $selectedContent = $candidate;
                    break;
                }
            }
        }

        $previewPayloads = $this->buildPreviewPayloads($contents, $csrfTokenManager);

        if ($request->isXmlHttpRequest()) {
            return new JsonResponse([
                'tableHtml' => $this->renderView('back_office/content/_table.html.twig', [
                    'contents' => $contents,
                ]),
                'previewHtml' => $this->renderView('back_office/content/_preview.html.twig', [
                    'selectedContent' => $selectedContent,
                ]),
                'previewPayloads' => $previewPayloads,
                'selectedId' => $selectedContent?->getId(),
                'visibleCount' => count($contents),
            ]);
        }

        return $this->render('back_office/content/index.html.twig', [
            'contents' => $contents,
            'selectedContent' => $selectedContent,
            'previewPayloads' => $previewPayloads,
            'filters' => [
                'type' => $type,
                'category' => $category,
                'q' => $query,
                'sort' => $sort,
            ],
            'categories' => $contentRepository->findDistinctCategories(),
            'stats' => [
                'total' => count($allContents),
                'visible' => count($contents),
                'articles' => count(array_filter($allContents, fn (Content $content): bool => $this->normalizeType($content->getType()) === 'Article')),
                'videos' => count(array_filter($allContents, fn (Content $content): bool => $this->normalizeType($content->getType()) === 'Video')),
            ],
        ]);
    }

    #[Route('/backoffice/content/new', name: 'back_content_new', methods: ['GET', 'POST'])]
    public function backNew(Request $request, EntityManagerInterface $entityManager, ContentRepository $contentRepository, ContentAiService $contentAiService): Response
    {
        if ($guard = $this->requireAdmin($request)) {
            return $guard;
        }

        $content = new Content();
        $content->setCreatedAt(new \DateTimeImmutable());
        $content->setUpvotes(0);
        $content->setDownvotes(0);
        $content->setUpvotersJson('[]');
        $content->setDownvotersJson('[]');

        $form = $this->createForm(ContentType::class, $content, [
            'category_autocomplete_url' => $this->generateUrl('back_content_category_suggestions'),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $contentAiService->refreshContentInsights($content);
            $duplicate = $contentAiService->findNearDuplicate(
                $content,
                $contentRepository->findBy([], ['createdAt' => 'DESC', 'id' => 'DESC']),
                0.94
            );

            if ($duplicate !== null) {
                $duplicateTitle = trim((string) $duplicate['content']->getTitle());
                $this->addFlash(
                    'error',
                    sprintf(
                        'This content is too similar to "%s" (%.0f%% semantic match). Please make it more distinct before saving.',
                        $duplicateTitle !== '' ? $duplicateTitle : 'another entry',
                        $duplicate['similarity'] * 100
                    )
                );

                return $this->render('back_office/content/new.html.twig', [
                    'content' => $content,
                    'form' => $form->createView(),
                ]);
            }

            $entityManager->persist($content);
            $entityManager->flush();

            $this->addFlash('success', 'Content created successfully.');

            return $this->redirectToRoute('back_content_index');
        }

        return $this->render('back_office/content/new.html.twig', [
            'content' => $content,
            'form' => $form->createView(),
        ]);
    }

    #[Route('/backoffice/content/{id<\d+>}/edit', name: 'back_content_edit', methods: ['GET', 'POST'])]
    public function backEdit(Content $content, Request $request, EntityManagerInterface $entityManager, ContentRepository $contentRepository, ContentAiService $contentAiService): Response
    {
        if ($guard = $this->requireAdmin($request)) {
            return $guard;
        }

        $form = $this->createForm(ContentType::class, $content, [
            'category_autocomplete_url' => $this->generateUrl('back_content_category_suggestions'),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $contentAiService->refreshContentInsights($content);
            $duplicate = $contentAiService->findNearDuplicate(
                $content,
                $contentRepository->findBy([], ['createdAt' => 'DESC', 'id' => 'DESC']),
                0.94
            );

            if ($duplicate !== null) {
                $duplicateTitle = trim((string) $duplicate['content']->getTitle());
                $this->addFlash(
                    'error',
                    sprintf(
                        'This content is too similar to "%s" (%.0f%% semantic match). Please make it more distinct before saving.',
                        $duplicateTitle !== '' ? $duplicateTitle : 'another entry',
                        $duplicate['similarity'] * 100
                    )
                );

                return $this->render('back_office/content/edit.html.twig', [
                    'content' => $content,
                    'form' => $form->createView(),
                ]);
            }

            $entityManager->flush();

            $this->addFlash('success', 'Content updated successfully.');

            return $this->redirectToRoute('back_content_index');
        }

        return $this->render('back_office/content/edit.html.twig', [
            'content' => $content,
            'form' => $form->createView(),
        ]);
    }

    #[Route('/backoffice/content/youtube-details', name: 'back_content_youtube_details', methods: ['GET'])]
    public function backYouTubeDetails(Request $request, YouTubeMetadataService $youTubeMetadataService): JsonResponse
    {
        if ($guard = $this->requireAdmin($request)) {
            return new JsonResponse(['message' => 'Unauthorized'], $guard->getStatusCode() ?: Response::HTTP_FORBIDDEN);
        }

        $url = trim((string) $request->query->get('url', ''));
        if ($url === '') {
            return new JsonResponse(['message' => 'Please provide a YouTube URL.'], Response::HTTP_BAD_REQUEST);
        }

        try {
            $details = $youTubeMetadataService->fetchByUrl($url);

            return new JsonResponse([
                'title' => $details['title'],
                'description' => $details['description'],
                'imageUrl' => $details['imageUrl'],
                'sourceUrl' => $details['sourceUrl'],
                'videoId' => $details['videoId'],
                'type' => 'Video',
            ]);
        } catch (\Throwable $exception) {
            return new JsonResponse([
                'message' => $exception->getMessage() !== '' ? $exception->getMessage() : 'Could not read YouTube metadata for that link.',
            ], Response::HTTP_BAD_REQUEST);
        }
    }

    #[Route('/backoffice/content/random-self-help', name: 'back_content_random_self_help', methods: ['GET'])]
    public function backRandomSelfHelp(Request $request, SelfHelpDiscoveryService $discoveryService): JsonResponse
    {
        if ($guard = $this->requireAdmin($request)) {
            return new JsonResponse(['message' => 'Unauthorized'], $guard->getStatusCode() ?: Response::HTTP_FORBIDDEN);
        }

        $queries = array_values(array_filter(array_map(
            static fn (string $query): string => trim($query),
            explode(',', (string) $request->query->get('queries', ''))
        ), static fn (string $query): bool => $query !== ''));
        $session = $request->hasSession() ? $request->getSession() : null;
        $recentDomains = [];
        if ($session !== null) {
            $recentDomains = array_values(array_filter(array_map(
                static fn (string $domain): string => mb_strtolower(trim($domain)),
                (array) $session->get('back_content_recent_import_domains', [])
            ), static fn (string $domain): bool => $domain !== ''));
        }

        try {
            $suggestion = $discoveryService->fetchRandomSuggestion($queries, $recentDomains);

            if ($session !== null) {
                $host = parse_url((string) $suggestion['sourceUrl'], PHP_URL_HOST);
                $domain = is_string($host)
                    ? preg_replace('~^www\.~', '', mb_strtolower($host))
                    : null;

                if ($domain !== null) {
                    $updatedDomains = array_values(array_filter(array_merge([$domain], $recentDomains), static fn (string $value): bool => $value !== ''));
                    $updatedDomains = array_values(array_unique($updatedDomains));
                    $session->set('back_content_recent_import_domains', array_slice($updatedDomains, 0, 6));
                }
            }

            return new JsonResponse($suggestion);
        } catch (\Throwable $exception) {
            return new JsonResponse([
                'message' => $exception->getMessage() !== '' ? $exception->getMessage() : 'Could not fetch a random self-help suggestion.',
            ], Response::HTTP_BAD_REQUEST);
        }
    }

    #[Route('/backoffice/content/category-suggestions', name: 'back_content_category_suggestions', methods: ['GET'])]
    public function backCategorySuggestions(ContentRepository $contentRepository, Request $request): JsonResponse
    {
        if ($guard = $this->requireAdmin($request)) {
            return new JsonResponse(['results' => []], Response::HTTP_FORBIDDEN);
        }

        $suggestions = array_map(static fn (string $category): array => [
            'value' => $category,
            'text' => $category,
        ], $contentRepository->findCategorySuggestions((string) $request->query->get('query', '')));

        return new JsonResponse(['results' => $suggestions]);
    }

    #[Route('/frontoffice/content/search-suggestions', name: 'front_content_search_suggestions', methods: ['GET'])]
    public function frontSearchSuggestions(
        ContentRepository $contentRepository,
        Request $request
    ): JsonResponse
    {
        if (!$request->hasSession() || !$request->getSession()->get('user_id')) {
            return new JsonResponse(['results' => []], Response::HTTP_FORBIDDEN);
        }

        $query = trim((string) $request->query->get('q', ''));
        if ($query === '') {
            return new JsonResponse(['results' => []]);
        }

        $matchedContents = $contentRepository->findSearchSuggestions($query, 8);

        $results = array_map(function (Content $content): array {
            $summarySource = trim((string) ($content->getAiSummary() ?: $content->getDescription() ?: $content->getSourceUrl() ?: ''));

            return [
                'id' => $content->getId(),
                'title' => (string) $content->getTitle(),
                'type' => $this->normalizeType($content->getType()),
                'category' => trim((string) $content->getCategory()) !== '' ? (string) $content->getCategory() : 'General',
                'summary' => $summarySource !== '' ? mb_strimwidth($summarySource, 0, 120, '...') : 'Open this post directly from the search list.',
                'url' => $this->generateUrl('front_content_show', ['id' => $content->getId()]),
            ];
        }, $matchedContents);

        return new JsonResponse(['results' => $results]);
    }

    #[Route('/backoffice/content/{id<\d+>}/delete', name: 'back_content_delete', methods: ['POST'])]
    public function backDelete(Content $content, Request $request, EntityManagerInterface $entityManager): Response
    {
        if ($guard = $this->requireAdmin($request)) {
            return $guard;
        }

        if ($this->isCsrfTokenValid('delete_content_' . $content->getId(), (string) $request->request->get('_token'))) {
            $entityManager->remove($content);
            $entityManager->flush();

            $this->addFlash('success', 'Content deleted successfully.');
        } else {
            $this->addFlash('error', 'Invalid delete request.');
        }

        return $this->redirectToRoute('back_content_index');
    }

    #[Route('/frontoffice/content/{id<\d+>}/upvote', name: 'front_content_upvote', methods: ['POST'])]
    public function frontUpvote(Content $content, Request $request, EntityManagerInterface $entityManager): Response
    {
        if ($guard = $this->requireFrontUser($request)) {
            return $guard;
        }

        if (!$this->isCsrfTokenValid('vote_content_up_' . $content->getId(), (string) $request->request->get('_token'))) {
            if ($request->isXmlHttpRequest()) {
                return new JsonResponse(['message' => 'Invalid vote request.'], Response::HTTP_BAD_REQUEST);
            }

            $this->addFlash('error', 'Invalid vote request.');

            return $this->redirectToSafePath($request, $this->generateUrl('front_content_show', ['id' => $content->getId()]));
        }

        $userId = (int) $request->getSession()->get('user_id');
        $voteState = $content->toggleUpvoteForUser($userId);
        $entityManager->flush();

        if ($request->isXmlHttpRequest()) {
            return new JsonResponse($this->buildVotePayload($content) + ['voteState' => $voteState]);
        }

        $this->addFlash('success', $this->createVoteFlashMessage($voteState, 'upvote'));

        return $this->redirectToSafePath($request, $this->generateUrl('front_content_show', ['id' => $content->getId()]));
    }

    #[Route('/frontoffice/content/{id<\d+>}/downvote', name: 'front_content_downvote', methods: ['POST'])]
    public function frontDownvote(Content $content, Request $request, EntityManagerInterface $entityManager): Response
    {
        if ($guard = $this->requireFrontUser($request)) {
            return $guard;
        }

        if (!$this->isCsrfTokenValid('vote_content_down_' . $content->getId(), (string) $request->request->get('_token'))) {
            if ($request->isXmlHttpRequest()) {
                return new JsonResponse(['message' => 'Invalid vote request.'], Response::HTTP_BAD_REQUEST);
            }

            $this->addFlash('error', 'Invalid vote request.');

            return $this->redirectToSafePath($request, $this->generateUrl('front_content_show', ['id' => $content->getId()]));
        }

        $userId = (int) $request->getSession()->get('user_id');
        $voteState = $content->toggleDownvoteForUser($userId);
        $entityManager->flush();

        if ($request->isXmlHttpRequest()) {
            return new JsonResponse($this->buildVotePayload($content) + ['voteState' => $voteState]);
        }

        $this->addFlash('success', $this->createVoteFlashMessage($voteState, 'downvote'));

        return $this->redirectToSafePath($request, $this->generateUrl('front_content_show', ['id' => $content->getId()]));
    }

    private function normalizeType(?string $rawType): string
    {
        $type = mb_strtolower(trim((string) $rawType));

        return match (true) {
            str_contains($type, 'video') => 'Video',
            str_contains($type, 'podcast'), str_contains($type, 'audio') => 'Podcast',
            default => 'Article',
        };
    }

    /**
     * @param Content[] $contents
     * @return Content[]
     */
    private function buildFeaturedContents(array $contents): array
    {
        if ($contents === []) {
            return [];
        }

        $currentWeekKey = (new \DateTimeImmutable('now'))->format('o-W');
        $weeklyContents = array_values(array_filter($contents, static function (Content $content) use ($currentWeekKey): bool {
            return $content->getCreatedAt()?->format('o-W') === $currentWeekKey;
        }));

        $this->sortContents($weeklyContents, 'score');
        $featuredContents = array_slice($weeklyContents, 0, 5);

        if (count($featuredContents) >= 5) {
            return $featuredContents;
        }

        $usedIds = [];
        foreach ($featuredContents as $content) {
            if ($content->getId() !== null) {
                $usedIds[$content->getId()] = true;
            }
        }

        $olderContents = array_values(array_filter($contents, static function (Content $content) use ($currentWeekKey, $usedIds): bool {
            $contentId = $content->getId();
            if ($contentId !== null && isset($usedIds[$contentId])) {
                return false;
            }

            return $content->getCreatedAt()?->format('o-W') !== $currentWeekKey;
        }));

        usort($olderContents, static function (Content $left, Content $right): int {
            $leftCreatedAt = $left->getCreatedAt();
            $rightCreatedAt = $right->getCreatedAt();
            $leftWeekTimestamp = $leftCreatedAt ? $leftCreatedAt->modify('monday this week')->setTime(0, 0)->getTimestamp() : 0;
            $rightWeekTimestamp = $rightCreatedAt ? $rightCreatedAt->modify('monday this week')->setTime(0, 0)->getTimestamp() : 0;

            if ($rightWeekTimestamp !== $leftWeekTimestamp) {
                return $rightWeekTimestamp <=> $leftWeekTimestamp;
            }

            $upvoteComparison = ($right->getUpvotes() ?? 0) <=> ($left->getUpvotes() ?? 0);
            if ($upvoteComparison !== 0) {
                return $upvoteComparison;
            }

            return ($right->getCreatedAt()?->getTimestamp() ?? 0) <=> ($left->getCreatedAt()?->getTimestamp() ?? 0);
        });

        foreach ($olderContents as $content) {
            $featuredContents[] = $content;
            if (count($featuredContents) >= 5) {
                break;
            }
        }

        if ($featuredContents === []) {
            $fallback = $contents;
            $this->sortContents($fallback, 'latest');

            return array_slice($fallback, 0, 5);
        }

        return $featuredContents;
    }

    /**
     * @param Content[] $contents
     */
    private function sortContents(array &$contents, string $sort): void
    {
        usort($contents, static function (Content $left, Content $right) use ($sort): int {
            return match ($sort) {
                'oldest' => ($left->getCreatedAt()?->getTimestamp() ?? 0) <=> ($right->getCreatedAt()?->getTimestamp() ?? 0),
                'score' => $right->getScore() <=> $left->getScore(),
                'upvotes' => ($right->getUpvotes() ?? 0) <=> ($left->getUpvotes() ?? 0),
                'title_asc' => strcasecmp((string) $left->getTitle(), (string) $right->getTitle()),
                'title_desc' => strcasecmp((string) $right->getTitle(), (string) $left->getTitle()),
                default => ($right->getCreatedAt()?->getTimestamp() ?? 0) <=> ($left->getCreatedAt()?->getTimestamp() ?? 0),
            };
        });
    }

    private function redirectToSafePath(Request $request, string $fallback): Response
    {
        $target = (string) $request->request->get('redirect', '');
        if ($target !== '' && str_starts_with($target, '/')) {
            return $this->redirect($target);
        }

        return $this->redirect($fallback);
    }

    /**
     * @return array{contentId:int|null, upvotes:int, downvotes:int, score:int}
     */
    private function buildVotePayload(Content $content): array
    {
        return [
            'entityType' => 'content',
            'contentId' => $content->getId(),
            'upvotes' => $content->getUpvotes() ?? 0,
            'downvotes' => $content->getDownvotes() ?? 0,
            'score' => $content->getScore(),
        ];
    }

    /**
     * @param Content[] $contents
     * @return array<string, array{
     *     id:int|null,
     *     title:string,
     *     type:string,
     *     category:string,
     *     score:int,
     *     createdLabel:string,
     *     sourceUrl:string,
     *     imageUrl:string,
     *     description:string,
     *     commentsCount:int,
     *     comments:list<array{
     *         id:int|null,
     *         userId:int|null,
     *         text:string,
     *         upvotes:int,
     *         downvotes:int|null,
     *         score:int,
     *         createdAt:int,
     *         createdLabel:string,
     *         moderationStatus:string,
     *         moderationReason:string|null,
     *         sentimentLabel:string,
     *         sentimentScore:float|int|null,
     *         approveUrl:string,
     *         approveToken:string,
     *         deleteUrl:string,
     *         deleteToken:string,
     *         redirectUrl:string
     *     }>
     * }>
     */
    private function buildPreviewPayloads(array $contents, CsrfTokenManagerInterface $csrfTokenManager): array
    {
        $payloads = [];

        foreach ($contents as $content) {
            $comments = array_map(
                fn (Comment $comment): array => [
                    'id' => $comment->getId(),
                    'userId' => $comment->getUserId(),
                    'text' => (string) $comment->getText(),
                    'upvotes' => $comment->getUpvotes() ?? 0,
                    'downvotes' => $comment->getDownvotes(),
                    'score' => $comment->getScore(),
                    'createdAt' => $comment->getCreatedAt()?->getTimestamp() ?? 0,
                    'createdLabel' => $comment->getCreatedAt()?->format('d M Y H:i') ?? 'Unknown date',
                    'moderationStatus' => $comment->getModerationStatus() ?: 'approved',
                    'moderationReason' => $comment->getModerationReason(),
                    'sentimentLabel' => $comment->getSentimentLabel() ?: 'neutral',
                    'sentimentScore' => $comment->getSentimentScore(),
                    'approveUrl' => $this->generateUrl('back_comment_approve', ['id' => $comment->getId()]),
                    'approveToken' => $csrfTokenManager->getToken('approve_comment_' . $comment->getId())->getValue(),
                    'deleteUrl' => $this->generateUrl('back_comment_delete', ['id' => $comment->getId()]),
                    'deleteToken' => $csrfTokenManager->getToken('delete_comment_' . $comment->getId())->getValue(),
                    'redirectUrl' => $this->generateUrl('back_content_index', ['preview' => $content->getId()]),
                ],
                $content->getComments()->toArray(),
            );

            usort($comments, static fn (array $left, array $right): int => $right['createdAt'] <=> $left['createdAt']);

            $payloadKey = $content->getId() !== null ? (string) $content->getId() : spl_object_hash($content);

            $payloads[$payloadKey] = [
                'id' => $content->getId(),
                'title' => (string) $content->getTitle(),
                'type' => $this->normalizeType($content->getType()),
                'category' => trim((string) $content->getCategory()) !== '' ? (string) $content->getCategory() : 'General',
                'score' => $content->getScore(),
                'createdLabel' => $content->getCreatedAt()?->format('d M Y H:i') ?? 'Unknown date',
                'sourceUrl' => $content->getSourceUrl() ?: '',
                'imageUrl' => $content->getImageUrl() ?: '',
                'description' => $content->getDescription() ?: 'No description provided yet.',
                'commentsCount' => count($comments),
                'comments' => $comments,
            ];
        }

        return $payloads;
    }

    private function requireFrontUser(Request $request): ?Response
    {
        $userId = $request->getSession()->get('user_id');
        $role = (string) $request->getSession()->get('user_role', '');

        if (!$userId) {
            return $this->redirectToRoute('login');
        }

        if ($role === 'ADMIN') {
            return $this->redirectToRoute('back_content_index');
        }

        return null;
    }

    private function requireAdmin(Request $request): ?Response
    {
        $userId = $request->getSession()->get('user_id');
        $role = (string) $request->getSession()->get('user_role', '');

        if (!$userId) {
            return $this->redirectToRoute('login');
        }

        return match ($role) {
            'ADMIN' => null,
            'THERAPIST' => $this->redirectToRoute('front_therapist_dashboard'),
            default => $this->redirectToRoute('front_content_index'),
        };
    }

    private function createVoteFlashMessage(string $voteState, string $direction): string
    {
        return match ($voteState) {
            'removed' => ucfirst($direction) . ' removed.',
            'switched' => 'Vote switched to ' . $direction . '.',
            default => ucfirst($direction) . ' recorded.',
        };
    }

    private function resolveCatalogSort(string $sort, string $query): string
    {
        $allowed = ['latest', 'oldest', 'score', 'upvotes', 'title_asc', 'title_desc', 'relevance'];
        if (!in_array($sort, $allowed, true)) {
            return trim($query) !== '' ? 'relevance' : 'latest';
        }

        if ($sort === 'relevance' && trim($query) === '') {
            return 'latest';
        }

        return $sort;
    }

    private function releaseReadOnlySession(Request $request): void
    {
        if (!$request->hasSession()) {
            return;
        }

        $session = $request->getSession();
        if ($session->isStarted()) {
            $session->save();
        }
    }

}
