<?php

namespace App\Service;

use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class CoachingTranslationService
{
    private const SESSION_KEY = 'coaching_lang';

    private const UI = [
        'en' => [
            'lang.switch' => 'Translate to French',
            'lang.back_to_english' => 'Back to English',
            'search.title' => 'Search plans across the coaching library',
            'search.subtitle' => 'Find coaching plans by topic, goal, or author.',
            'search.placeholder' => 'Search stress, sleep, confidence, routines...',
            'search.button' => 'Search',
            'reset.button' => 'Reset',
            'hero.kicker' => 'Coaching Module',
            'hero.coach.title' => 'Your plans first, the full site library right after.',
            'hero.viewer.title' => 'Browse the coaching plans library.',
            'hero.coach.subtitle' => 'Create and manage your own coaching plans, then browse published plans from across the platform.',
            'hero.viewer.subtitle' => 'Review available coaching plans and their exercises in one organized list.',
            'hero.own_visible' => 'of your plans visible',
            'hero.site_visible' => 'site plans visible',
            'hero.total_plans' => 'total plans',
            'hero.exercises' => 'exercises',
            'module.overview' => 'Module overview',
            'module.overview.copy' => 'Access coaching plans, review exercises, and keep your progress in one focused module.',
            'button.create_plan' => 'Create plan',
            'button.view_your_plans' => 'View your plans',
            'button.open_library' => 'Open plan library',
            'button.analyze_mood' => 'Analyze mood',
            'button.start_camera' => 'Start camera',
            'button.capture_mood' => 'Analyze now',
            'button.close' => 'Close',
            'rewards.title' => 'Your Progress',
            'rewards.subtitle' => 'Earn XP and unlock coaching badges by completing exercises.',
            'rewards.level' => 'Level',
            'rewards.to_next_level' => 'to next level',
            'rewards.badges' => 'Badges',
            'rewards.completed_exercises' => 'completed exercises',
            'rewards.completed_plans' => 'plans explored',
            'section.latest_plans' => 'Your latest plans',
            'section.latest_plans.subtitle' => 'A quick look at the newest plans attached to your coach account.',
            'meta.owned_by_you' => 'Owned by you',
            'link.open_plan' => 'Open plan',
            'section.your_library' => 'Your plan library',
            'section.site_plans' => 'Other site plans',
            'section.library' => 'Coaching plan library',
            'section.favorites' => 'Favorite plans',
            'section.favorites.subtitle' => 'The plans you saved for quick access.',
            'section.top_favorite' => 'Top favorite plan',
            'section.top_favorite.subtitle' => 'The plan from your library that patients saved the most.',
            'button.add_exercise' => 'Add exercise',
            'button.view_plan' => 'View plan',
            'button.ai_summary' => 'AI Summary',
            'button.favorite' => 'Favorite plan',
            'button.unfavorite' => 'Remove favorite',
            'meta.favorite' => 'Favorite',
            'meta.favorites_count' => 'favorites',
            'meta.saved_by_patients' => 'saved by patients',
            'meta.coach_prefix' => 'Coach',
            'empty.own_plans' => 'None of your plans match the current search yet.',
            'empty.other_plans' => 'No other site plans match the current search right now.',
            'empty.favorites' => 'No favorite plans yet. Tap the heart on a plan card to save one.',
            'detail.back_to_plans' => 'Back to plans',
            'detail.edit_plan' => 'Edit plan',
            'detail.coaching_plan' => 'Coaching Plan',
            'detail.image_available' => 'Image available',
            'detail.no_image' => 'No image yet',
            'detail.your_progress' => 'Your progress',
            'detail.exercises_completed' => 'exercises completed',
            'detail.goals' => 'Goals',
            'detail.no_goals' => 'No specific goals were documented for this plan yet.',
            'detail.exercises' => 'Exercises',
            'detail.inside_plan' => 'inside this plan.',
            'detail.no_exercises' => 'No exercises have been added to this plan yet.',
            'detail.plan_snapshot' => 'Plan snapshot',
            'detail.assigned_coach' => 'Assigned coach',
            'detail.image' => 'Image',
            'detail.available' => 'Available',
            'detail.pending' => 'Pending',
            'analytics.title' => 'Plan analytics',
            'analytics.subtitle' => 'A live breakdown of your exercise progress inside this plan.',
            'analytics.show_button' => 'Show analytics',
            'analytics.completion_rate' => 'Completion rate',
            'analytics.completed' => 'Completed',
            'analytics.in_progress' => 'In progress',
            'analytics.not_started' => 'Not started',
            'analytics.skipped' => 'Skipped',
            'summary.title' => 'AI Plan Summary',
            'summary.subtitle' => 'A short simple overview of this coaching plan.',
            'mood.title' => 'Mood analysis',
            'mood.subtitle' => 'Open your camera, detect a mood hint, and get a matching plan plus exercises.',
            'mood.modal_title' => 'Analyze your mood',
            'mood.modal_copy' => 'Use one camera snapshot to detect a mood hint and suggest the next best coaching step.',
            'mood.status_idle' => 'Camera is off. Start when you are ready.',
            'mood.status_loading' => 'Loading the mood models...',
            'mood.status_ready' => 'Camera is ready. Look at the camera and analyze when you feel comfortable.',
            'mood.status_detecting' => 'Analyzing your facial expression...',
            'mood.status_no_face' => 'No face was detected clearly. Try a little more light and face the camera directly.',
            'mood.status_error' => 'Mood analysis is unavailable right now.',
            'mood.detected' => 'Detected mood',
            'mood.result_title' => 'Mood-based recommendation',
            'mood.result_subtitle' => 'A coaching suggestion based on the expression hint from your camera snapshot.',
            'mood.open_plan' => 'Open recommended plan',
            'mood.exercises' => 'Suggested exercises',
            'mood.disclaimer' => 'This is a wellness suggestion, not a diagnosis.',
            'advice.title' => 'Advice for this plan',
            'advice.subtitle' => 'A gentle suggestion to help you move through the next step.',
            'exercise.back_to_plan' => 'Back to plan',
            'exercise.edit' => 'Edit exercise',
            'exercise.title' => 'Exercise',
            'exercise.minutes' => 'minutes',
            'exercise.delete' => 'Delete exercise',
            'exercise.your_status' => 'Your status',
            'exercise.save_progress' => 'Save progress',
            'exercise.instructions' => 'Instructions',
            'exercise.details' => 'Exercise details',
            'form.cancel' => 'Cancel',
            'form.create_plan.title' => 'Create a coaching plan your clients can actually follow.',
            'form.create_plan.subtitle' => 'Define the title, describe the intent, list the goals, and optionally attach a visual for the plan card.',
            'form.plan_overview' => 'Plan overview',
            'form.goals' => 'Goals',
            'form.be_concrete' => 'Be concrete',
            'form.exercises_label' => 'Exercises',
            'form.add_later' => 'Add later',
            'form.visual' => 'Visual',
            'form.optional' => 'Optional',
            'form.new_plan' => 'New coaching plan',
            'form.create_plan' => 'Create plan',
            'form.edit_plan.title' => 'Edit coaching plan',
            'form.save_changes' => 'Save changes',
            'form.update_plan_prefix' => 'Update',
            'form.edit_plan.subtitle' => 'Refresh the description, tighten the goals, or replace the image while keeping the plan linked to the same coach profile.',
            'form.current_snapshot' => 'Current snapshot',
            'form.coach' => 'Coach',
            'form.unknown_coach' => 'Unknown coach',
            'form.create_exercise.title' => 'Add a new exercise to',
            'form.create_exercise.subtitle' => 'Keep the instructions concise, choose an appropriate difficulty, and add a visual if the exercise benefits from one.',
            'form.plan_context' => 'Plan context',
            'form.exercises_now' => 'Exercises now',
            'form.new_exercise' => 'New exercise',
            'form.create_exercise' => 'Create exercise',
            'form.edit_exercise.title' => 'Edit exercise',
            'form.update_exercise_prefix' => 'Update',
            'form.edit_exercise.subtitle' => 'Adjust the exercise instructions, fine-tune the difficulty, or replace the visual while keeping it in the same plan.',
            'form.exercise_snapshot' => 'Exercise snapshot',
            'form.difficulty' => 'Difficulty',
            'placeholder.no_description' => 'No description available yet.',
        ],
        'fr' => [
            'lang.switch' => 'Traduire en français',
            'lang.back_to_english' => 'Revenir à l’anglais',
            'search.title' => 'Rechercher dans la bibliothèque de coaching',
            'search.subtitle' => 'Trouvez des plans de coaching par sujet, objectif ou auteur.',
            'search.placeholder' => 'Rechercher stress, sommeil, confiance, routines...',
            'search.button' => 'Rechercher',
            'reset.button' => 'Réinitialiser',
            'hero.kicker' => 'Module de coaching',
            'hero.coach.title' => 'Vos plans d’abord, puis toute la bibliothèque du site.',
            'hero.viewer.title' => 'Parcourez la bibliothèque des plans de coaching.',
            'hero.coach.subtitle' => 'Créez et gérez vos propres plans de coaching, puis parcourez les plans publiés sur la plateforme.',
            'hero.viewer.subtitle' => 'Consultez les plans de coaching disponibles et leurs exercices dans une liste organisée.',
            'hero.own_visible' => 'de vos plans visibles',
            'hero.site_visible' => 'plans du site visibles',
            'hero.total_plans' => 'plans au total',
            'hero.exercises' => 'exercices',
            'module.overview' => 'Vue du module',
            'module.overview.copy' => 'Accédez aux plans de coaching, consultez les exercices et gardez votre progression dans un seul module.',
            'button.create_plan' => 'Créer un plan',
            'button.view_your_plans' => 'Voir vos plans',
            'button.open_library' => 'Ouvrir la bibliothèque',
            'button.analyze_mood' => 'Analyser l’humeur',
            'button.start_camera' => 'Démarrer la caméra',
            'button.capture_mood' => 'Analyser maintenant',
            'button.close' => 'Fermer',
            'rewards.title' => 'Votre progression',
            'rewards.subtitle' => 'Gagnez de l’XP et débloquez des badges de coaching en terminant des exercices.',
            'rewards.level' => 'Niveau',
            'rewards.to_next_level' => 'avant le niveau suivant',
            'rewards.badges' => 'Badges',
            'rewards.completed_exercises' => 'exercices terminés',
            'rewards.completed_plans' => 'plans explorés',
            'section.latest_plans' => 'Vos derniers plans',
            'section.latest_plans.subtitle' => 'Un aperçu rapide des plans les plus récents liés à votre compte coach.',
            'meta.owned_by_you' => 'Vous appartient',
            'link.open_plan' => 'Ouvrir le plan',
            'section.your_library' => 'Votre bibliothèque de plans',
            'section.site_plans' => 'Autres plans du site',
            'section.library' => 'Bibliothèque des plans de coaching',
            'section.favorites' => 'Plans favoris',
            'section.favorites.subtitle' => 'Les plans que vous avez enregistrés pour y revenir rapidement.',
            'section.top_favorite' => 'Plan le plus favori',
            'section.top_favorite.subtitle' => 'Le plan de votre bibliothèque que les patients ont le plus enregistré.',
            'button.add_exercise' => 'Ajouter un exercice',
            'button.view_plan' => 'Voir le plan',
            'button.ai_summary' => 'Résumé IA',
            'button.favorite' => 'Ajouter aux favoris',
            'button.unfavorite' => 'Retirer des favoris',
            'meta.favorite' => 'Favori',
            'meta.favorites_count' => 'favoris',
            'meta.saved_by_patients' => 'enregistré(s) par des patients',
            'meta.coach_prefix' => 'Coach',
            'empty.own_plans' => 'Aucun de vos plans ne correspond à la recherche actuelle.',
            'empty.other_plans' => 'Aucun autre plan du site ne correspond à la recherche actuelle.',
            'empty.favorites' => 'Aucun plan favori pour le moment. Touchez le cœur sur une carte pour en enregistrer un.',
            'detail.back_to_plans' => 'Retour aux plans',
            'detail.edit_plan' => 'Modifier le plan',
            'detail.coaching_plan' => 'Plan de coaching',
            'detail.image_available' => 'Image disponible',
            'detail.no_image' => 'Pas encore d’image',
            'detail.your_progress' => 'Votre progression',
            'detail.exercises_completed' => 'exercices terminés',
            'detail.goals' => 'Objectifs',
            'detail.no_goals' => 'Aucun objectif précis n’a encore été défini pour ce plan.',
            'detail.exercises' => 'Exercices',
            'detail.inside_plan' => 'dans ce plan.',
            'detail.no_exercises' => 'Aucun exercice n’a encore été ajouté à ce plan.',
            'detail.plan_snapshot' => 'Aperçu du plan',
            'detail.assigned_coach' => 'Coach assigné',
            'detail.image' => 'Image',
            'detail.available' => 'Disponible',
            'detail.pending' => 'En attente',
            'analytics.title' => 'Analyses du plan',
            'analytics.subtitle' => 'Une répartition en direct de votre progression dans les exercices de ce plan.',
            'analytics.show_button' => 'Voir les analyses',
            'analytics.completion_rate' => 'Taux d’achèvement',
            'analytics.completed' => 'Terminés',
            'analytics.in_progress' => 'En cours',
            'analytics.not_started' => 'Non commencés',
            'analytics.skipped' => 'Ignorés',
            'summary.title' => 'Résumé IA du plan',
            'summary.subtitle' => 'Un aperçu court et simple de ce plan de coaching.',
            'mood.title' => 'Analyse d’humeur',
            'mood.subtitle' => 'Ouvrez votre caméra, détectez un indice d’humeur et obtenez un plan avec des exercices adaptés.',
            'mood.modal_title' => 'Analyser votre humeur',
            'mood.modal_copy' => 'Utilisez une capture caméra pour détecter un indice d’humeur et suggérer la prochaine meilleure étape de coaching.',
            'mood.status_idle' => 'La caméra est arrêtée. Démarrez quand vous êtes prêt.',
            'mood.status_loading' => 'Chargement des modèles d’analyse...',
            'mood.status_ready' => 'La caméra est prête. Regardez la caméra puis lancez l’analyse quand vous vous sentez prêt.',
            'mood.status_detecting' => 'Analyse de votre expression faciale...',
            'mood.status_no_face' => 'Aucun visage n’a été détecté clairement. Essayez avec plus de lumière et regardez la caméra de face.',
            'mood.status_error' => 'L’analyse d’humeur est indisponible pour le moment.',
            'mood.detected' => 'Humeur détectée',
            'mood.result_title' => 'Recommandation selon l’humeur',
            'mood.result_subtitle' => 'Une suggestion de coaching basée sur l’indice d’expression détecté par votre caméra.',
            'mood.open_plan' => 'Ouvrir le plan recommandé',
            'mood.exercises' => 'Exercices suggérés',
            'mood.disclaimer' => 'Ceci est une suggestion de bien-être, pas un diagnostic.',
            'advice.title' => 'Conseil pour ce plan',
            'advice.subtitle' => 'Une suggestion douce pour vous aider à avancer dans la prochaine étape.',
            'exercise.back_to_plan' => 'Retour au plan',
            'exercise.edit' => 'Modifier l’exercice',
            'exercise.title' => 'Exercice',
            'exercise.minutes' => 'minutes',
            'exercise.delete' => 'Supprimer l’exercice',
            'exercise.your_status' => 'Votre statut',
            'exercise.save_progress' => 'Enregistrer la progression',
            'exercise.instructions' => 'Instructions',
            'exercise.details' => 'Détails de l’exercice',
            'form.cancel' => 'Annuler',
            'form.create_plan.title' => 'Créez un plan de coaching que vos clients peuvent réellement suivre.',
            'form.create_plan.subtitle' => 'Définissez le titre, décrivez l’intention, listez les objectifs et ajoutez éventuellement un visuel pour la carte du plan.',
            'form.plan_overview' => 'Aperçu du plan',
            'form.goals' => 'Objectifs',
            'form.be_concrete' => 'Soyez concret',
            'form.exercises_label' => 'Exercices',
            'form.add_later' => 'Ajoutez-les plus tard',
            'form.visual' => 'Visuel',
            'form.optional' => 'Optionnel',
            'form.new_plan' => 'Nouveau plan de coaching',
            'form.create_plan' => 'Créer le plan',
            'form.edit_plan.title' => 'Modifier le plan de coaching',
            'form.save_changes' => 'Enregistrer les modifications',
            'form.update_plan_prefix' => 'Mettre à jour',
            'form.edit_plan.subtitle' => 'Mettez à jour la description, affinez les objectifs ou remplacez l’image tout en gardant le plan lié au même profil coach.',
            'form.current_snapshot' => 'Aperçu actuel',
            'form.coach' => 'Coach',
            'form.unknown_coach' => 'Coach inconnu',
            'form.create_exercise.title' => 'Ajouter un nouvel exercice à',
            'form.create_exercise.subtitle' => 'Gardez les instructions concises, choisissez une difficulté adaptée et ajoutez un visuel si l’exercice en bénéficie.',
            'form.plan_context' => 'Contexte du plan',
            'form.exercises_now' => 'Exercices actuellement',
            'form.new_exercise' => 'Nouvel exercice',
            'form.create_exercise' => 'Créer l’exercice',
            'form.edit_exercise.title' => 'Modifier l’exercice',
            'form.update_exercise_prefix' => 'Mettre à jour',
            'form.edit_exercise.subtitle' => 'Ajustez les instructions, affinez la difficulté ou remplacez le visuel tout en gardant l’exercice dans le même plan.',
            'form.exercise_snapshot' => 'Aperçu de l’exercice',
            'form.difficulty' => 'Difficulté',
            'placeholder.no_description' => 'Aucune description disponible pour le moment.',
        ],
    ];

    public function __construct(
        private readonly RequestStack $requestStack,
        private readonly HttpClientInterface $httpClient,
        private readonly CacheInterface $cache,
    ) {
    }

    public function getCurrentLanguage(): string
    {
        $session = $this->requestStack->getSession();
        $lang = (string) $session->get(self::SESSION_KEY, 'en');

        return in_array($lang, ['en', 'fr'], true) ? $lang : 'en';
    }

    public function setCurrentLanguage(string $lang): void
    {
        $session = $this->requestStack->getSession();
        $session->set(self::SESSION_KEY, in_array($lang, ['en', 'fr'], true) ? $lang : 'en');
    }

    public function ui(string $key): string
    {
        $lang = $this->getCurrentLanguage();

        return self::UI[$lang][$key] ?? self::UI['en'][$key] ?? $key;
    }

    public function translate(?string $text): string
    {
        $text = trim((string) $text);

        if ($text === '' || $this->getCurrentLanguage() !== 'fr') {
            return $text;
        }

        return $this->cache->get('coach_translate_fr_' . md5($text), function (ItemInterface $item) use ($text): string {
            $item->expiresAfter(604800);

            try {
                $response = $this->httpClient->request('GET', 'https://api.mymemory.translated.net/get', [
                    'query' => [
                        'q' => $text,
                        'langpair' => 'en|fr',
                    ],
                    'timeout' => 12,
                ]);

                if ($response->getStatusCode() !== Response::HTTP_OK) {
                    return $text;
                }

                $payload = $response->toArray(false);
                $translated = trim((string) ($payload['responseData']['translatedText'] ?? ''));

                return $translated !== '' ? $translated : $text;
            } catch (\Throwable) {
                return $text;
            }
        });
    }

    public function translateDifficulty(?string $difficulty): string
    {
        $difficulty = trim((string) $difficulty);

        if ($this->getCurrentLanguage() !== 'fr') {
            return $difficulty;
        }

        return match ($difficulty) {
            'Easy' => 'Facile',
            'Medium' => 'Moyen',
            'Hard' => 'Difficile',
            'Not Started' => 'Pas commencé',
            'In Progress' => 'En cours',
            'Completed' => 'Terminé',
            'Skipped' => 'Ignoré',
            default => $this->translate($difficulty),
        };
    }
}
