<?php

namespace App\Controller;

use App\Entity\Comment;
use App\Entity\Content;
use App\Form\CommentType;
use App\Repository\CommentRepository;
use App\Repository\ContentRepository;
use App\Repository\UserRepository;
use App\Service\CommentInsightService;
use App\Service\ContentEmbedService;
use App\Service\ContentRecommendationService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Form\FormInterface;

final class CommentController extends AbstractController
{
    #[Route('/frontoffice/content/{id}/comment', name: 'front_comment_add', methods: ['POST'])]
    public function add(
        Content $content,
        Request $request,
        EntityManagerInterface $entityManager,
        CommentRepository $commentRepository,
        ContentRepository $contentRepository,
        ContentRecommendationService $recommendationService,
        ContentEmbedService $contentEmbedService,
        CommentInsightService $commentInsightService,
        UserRepository $userRepository
    ): Response
    {
        if ($guard = $this->requireFrontUser($request)) {
            return $guard;
        }

        $comment = new Comment();
        $comment->setContent($content);
        $comment->setCreatedAt(new \DateTimeImmutable());
        $comment->setUpvotes(0);
        $comment->setUpvotersJson('[]');
        $comment->setDownvotersJson('[]');

        $comment->setUserId((int) $request->getSession()->get('user_id'));

        $form = $this->createForm(CommentType::class, $comment);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $insight = $commentInsightService->analyze((string) $comment->getText());
            $comment
                ->setSentimentLabel($insight['sentimentLabel'])
                ->setSentimentScore($insight['sentimentScore'])
                ->setModerationStatus($insight['moderationStatus'])
                ->setModerationReason($insight['moderationReason'])
                ->setModeratedAt(new \DateTimeImmutable());

            $entityManager->persist($comment);
            $entityManager->flush();

            if ($comment->isVisibleOnFront()) {
                $this->addFlash('success', 'Comment added successfully.');
            } else {
                $this->addFlash('error', 'Your comment was submitted for moderation before it can appear publicly.');
            }

            return $this->redirectToRoute('front_content_show', ['id' => $content->getId()]);
        }

        $this->addFlash('error', 'Could not add the comment. Please check the form.');

        return $this->renderContentShow(
            $content,
            $form,
            $commentRepository,
            $contentRepository,
            $recommendationService,
            $contentEmbedService,
            $userRepository,
            (int) $request->getSession()->get('user_id')
        );
    }

    #[Route('/frontoffice/comment/{id}/upvote', name: 'front_comment_upvote', methods: ['POST'])]
    public function upvote(Comment $comment, Request $request, EntityManagerInterface $entityManager): Response
    {
        if ($guard = $this->requireFrontUser($request)) {
            return $guard;
        }

        if (!$this->isCsrfTokenValid('vote_comment_up_' . $comment->getId(), (string) $request->request->get('_token'))) {
            if ($request->isXmlHttpRequest()) {
                return new JsonResponse(['message' => 'Invalid vote request.'], Response::HTTP_BAD_REQUEST);
            }

            $this->addFlash('error', 'Invalid vote request.');

            return $this->redirectToSafePath($request, $this->generateUrl('front_content_show', ['id' => $comment->getContent()?->getId()]));
        }

        $userId = (int) $request->getSession()->get('user_id');
        $voteState = $comment->toggleUpvoteForUser($userId);
        $entityManager->flush();

        if ($request->isXmlHttpRequest()) {
            return new JsonResponse($this->buildVotePayload($comment) + ['voteState' => $voteState]);
        }

        $this->addFlash('success', $this->createVoteFlashMessage($voteState, 'upvote'));

        return $this->redirectToSafePath($request, $this->generateUrl('front_content_show', ['id' => $comment->getContent()?->getId()]));
    }

    #[Route('/frontoffice/comment/{id}/downvote', name: 'front_comment_downvote', methods: ['POST'])]
    public function downvote(Comment $comment, Request $request, EntityManagerInterface $entityManager): Response
    {
        if ($guard = $this->requireFrontUser($request)) {
            return $guard;
        }

        if (!$this->isCsrfTokenValid('vote_comment_down_' . $comment->getId(), (string) $request->request->get('_token'))) {
            if ($request->isXmlHttpRequest()) {
                return new JsonResponse(['message' => 'Invalid vote request.'], Response::HTTP_BAD_REQUEST);
            }

            $this->addFlash('error', 'Invalid vote request.');

            return $this->redirectToSafePath($request, $this->generateUrl('front_content_show', ['id' => $comment->getContent()?->getId()]));
        }

        $userId = (int) $request->getSession()->get('user_id');
        $voteState = $comment->toggleDownvoteForUser($userId);
        $entityManager->flush();

        if ($request->isXmlHttpRequest()) {
            return new JsonResponse($this->buildVotePayload($comment) + ['voteState' => $voteState]);
        }

        $this->addFlash('success', $this->createVoteFlashMessage($voteState, 'downvote'));

        return $this->redirectToSafePath($request, $this->generateUrl('front_content_show', ['id' => $comment->getContent()?->getId()]));
    }

    #[Route('/backoffice/comment', name: 'back_comment_index', methods: ['GET'])]
    public function backIndex(Request $request): Response
    {
        if ($guard = $this->requireAdmin($request)) {
            return $guard;
        }
        return $this->redirectToRoute('back_content_index');
    }

    #[Route('/backoffice/comment/{id}/approve', name: 'back_comment_approve', methods: ['POST'])]
    public function backApprove(Comment $comment, Request $request, EntityManagerInterface $entityManager): Response
    {
        if ($guard = $this->requireAdmin($request)) {
            return $guard;
        }

        if ($this->isCsrfTokenValid('approve_comment_' . $comment->getId(), (string) $request->request->get('_token'))) {
            $comment
                ->setModerationStatus('approved')
                ->setModerationReason(null)
                ->setModeratedAt(new \DateTimeImmutable());
            $entityManager->flush();
            $this->addFlash('success', 'Comment approved.');
        } else {
            $this->addFlash('error', 'Invalid moderation request.');
        }

        return $this->redirectToSafePath($request, $this->generateUrl('back_comment_index'));
    }

    #[Route('/backoffice/comment/{id}/flag', name: 'back_comment_flag', methods: ['POST'])]
    public function backFlag(Comment $comment, Request $request, EntityManagerInterface $entityManager): Response
    {
        if ($guard = $this->requireAdmin($request)) {
            return $guard;
        }

        if ($this->isCsrfTokenValid('flag_comment_' . $comment->getId(), (string) $request->request->get('_token'))) {
            $comment
                ->setModerationStatus('flagged')
                ->setModerationReason($comment->getModerationReason() ?: 'Flagged manually by an administrator.')
                ->setModeratedAt(new \DateTimeImmutable());
            $entityManager->flush();
            $this->addFlash('success', 'Comment flagged.');
        } else {
            $this->addFlash('error', 'Invalid moderation request.');
        }

        return $this->redirectToSafePath($request, $this->generateUrl('back_comment_index'));
    }

    #[Route('/backoffice/comment/{id}/delete', name: 'back_comment_delete', methods: ['POST'])]
    public function backDelete(Comment $comment, Request $request, EntityManagerInterface $entityManager): Response
    {
        if ($guard = $this->requireAdmin($request)) {
            return $guard;
        }

        if ($this->isCsrfTokenValid('delete_comment_' . $comment->getId(), (string) $request->request->get('_token'))) {
            $entityManager->remove($comment);
            $entityManager->flush();

            $this->addFlash('success', 'Comment deleted successfully.');
        } else {
            $this->addFlash('error', 'Invalid delete request.');
        }

        return $this->redirectToSafePath($request, $this->generateUrl('back_comment_index'));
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
     * @return array{entityType:string, commentId:int|null, upvotes:int, downvotes:int, score:int}
     */
    private function buildVotePayload(Comment $comment): array
    {
        return [
            'entityType' => 'comment',
            'commentId' => $comment->getId(),
            'upvotes' => $comment->getUpvotes() ?? 0,
            'downvotes' => $comment->getDownvotes(),
            'score' => $comment->getScore(),
        ];
    }

    /**
     * @param FormInterface<mixed> $commentForm
     */
    private function renderContentShow(
        Content $content,
        FormInterface $commentForm,
        CommentRepository $commentRepository,
        ContentRepository $contentRepository,
        ContentRecommendationService $recommendationService,
        ContentEmbedService $contentEmbedService,
        UserRepository $userRepository,
        int $currentUserId
    ): Response
    {
        $comments = array_values(array_filter(
            $commentRepository->findBy(['content' => $content], ['createdAt' => 'DESC', 'id' => 'DESC']),
            static fn (Comment $comment): bool => $comment->isVisibleOnFront(),
        ));

        $authorMap = [];
        $authorIds = array_values(array_unique(array_filter(array_map(
            static fn (Comment $comment): ?int => $comment->getUserId(),
            $comments,
        ))));
        if ($authorIds !== []) {
            foreach ($userRepository->findBy(['id' => $authorIds]) as $user) {
                $authorMap[$user->getId()] = $user->getName();
            }
        }

        $relatedContents = [];
        $allContents = $contentRepository->findBy([], ['createdAt' => 'DESC', 'id' => 'DESC']);
        foreach ($allContents as $candidate) {
            if ($candidate->getId() === $content->getId()) {
                continue;
            }

            if ($content->getCategory() !== null && $content->getCategory() !== '' && $candidate->getCategory() === $content->getCategory()) {
                $relatedContents[] = $candidate;
            }
        }

        if (count($relatedContents) < 3) {
            foreach ($allContents as $candidate) {
                if ($candidate->getId() === $content->getId()) {
                    continue;
                }

                if (!in_array($candidate, $relatedContents, true)) {
                    $relatedContents[] = $candidate;
                }

                if (count($relatedContents) >= 3) {
                    break;
                }
            }
        }

        return $this->render('front_office/content/show.html.twig', [
            'content' => $content,
            'comments' => $comments,
            'commentUserNames' => $authorMap,
            'commentForm' => $commentForm->createView(),
            'relatedContents' => array_slice($relatedContents, 0, 3),
            'recommendedContents' => $currentUserId > 0 ? $recommendationService->recommendForUser($currentUserId, $allContents, $commentRepository->findAll(), $content, 10) : [],
            'commentSort' => 'newest',
            'contentEmbed' => $contentEmbedService->buildEmbed($content->getSourceUrl()),
        ]);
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
}
