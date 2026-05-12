# MindNest

MindNest is a role-based mental wellness and digital therapy platform built with Symfony 6.4. It brings together therapy session management, AI-assisted journaling, coaching plans, self-help content discovery, quiz-based reflection, peer-support community spaces, and an admin back office in one application.

The project aims to make mental health support more structured, more accessible, and more personalized by combining care workflows with thoughtful product design, automation, and AI-powered guidance.

## Table of Contents

- [Vision](#vision)
- [Core Modules](#core-modules)
- [User Roles](#user-roles)
- [Key Features](#key-features)
- [Technical Stack](#technical-stack)
- [Symfony Bundles and Libraries](#symfony-bundles-and-libraries)
- [Project Structure](#project-structure)
- [Architecture Notes](#architecture-notes)
- [AI and External Integrations](#ai-and-external-integrations)
- [Background Jobs and Automation](#background-jobs-and-automation)
- [Installation](#installation)
- [Environment Configuration](#environment-configuration)
- [Running the Project](#running-the-project)
- [Testing and Quality](#testing-and-quality)
- [Security Notes](#security-notes)
- [Future Improvements](#future-improvements)
- [License](#license)

## Vision

MindNest was designed as more than a CRUD application. The goal is to create a digital support ecosystem where:

- patients can access structured mental wellness tools in one place,
- therapists can manage sessions and understand patient feedback more effectively,
- coaches can create and share actionable guidance plans,
- administrators can supervise content quality, user verification, and platform health,
- AI features help personalize support without replacing the human care experience.

In practical terms, MindNest connects scheduling, reflection, community, content, and progress tracking into a single experience focused on continuity of care and emotional support.

## Core Modules

### 1. Authentication and Access Control

- Traditional signup and login flows
- Google OAuth login
- Password reset flow by email
- Rate-limited login attempts
- Role-aware redirection and workspace access
- Professional account approval workflow for therapists and coaches
- Stripe Identity-based verification flow for eligible professional accounts
- Email hygiene and breach-aware password checks

### 2. Therapy Session Management

- Patient session booking, rescheduling, cancellation, and tracking
- Therapist dashboard for managing assigned sessions
- Conflict detection with suggested alternative slots
- Session status automation based on attendance and call activity
- Waiting room access control with time-window enforcement
- QR-code and PDF support around session experiences and reports
- Email and push notifications for booking, reminders, reschedules, cancellations, and completions

### 3. AI Journal and Emotional Reflection

- Personal journal creation, editing, deletion, and filtering
- Mood analysis on journal entries
- Emotional trend generation from recent entries
- Predictive mood analysis from recent activity
- Crisis-support checks for high-risk journal content
- AI-generated prompts for deeper reflection
- PDF insight generation and email delivery for journal analysis
- Audio-to-text transcription support for journal input
- Community chat space linked to the journaling area

### 4. Quiz and Reflection Space

- Therapist-created quizzes with dynamic questions
- Patient quiz participation and scoring
- Reflection labels and personalized book recommendations
- Quiz-based predictive insight extensions
- Participant discussion discovery
- Direct messaging between quiz participants
- Lightweight social interactions enriched with GIF search and Sudoku mini-game support

### 5. Coaching Workspace

- Coaching plan creation and editing
- AI-generated coaching plans
- AI plan summaries
- AI-assisted plan recommendations for patients
- Favorite plans and coach notifications
- Exercise progress tracking
- Gamification and streak-style motivation
- Progress analytics using charts
- Multilingual coaching interface support
- Media upload for plans and exercises

### 6. Content Discovery and Community Learning

- Curated self-help content feed
- Content categories, filtering, and sorting
- Content recommendations based on user activity
- AI-generated content summaries and related-content matching
- Near-duplicate detection for content quality control
- Commenting, voting, and moderation support
- YouTube metadata enrichment
- Self-help content suggestion tooling for admins

### 7. Community Rooms and Shared Spaces

- WorkAdventure-powered peer-support rooms
- Dynamic room creation and joining endpoints
- Secure short-lived access tokens for room access
- Session-specific waiting rooms
- Shared virtual room workflows for support and conversation

### 8. Profiles, Insights, and Administration

- User profile editing with completion scoring
- AI profile summaries
- Therapist matching recommendations for patients
- Admin dashboard with platform metrics
- User review and professional verification support
- Content, coaching, feedback, and session oversight from the back office

## User Roles

MindNest currently supports several application roles:

- `PATIENT`: books sessions, writes journals, takes quizzes, consumes content, joins rooms, and tracks progress
- `THERAPIST`: manages sessions, creates quizzes, views feedback, and accesses therapist dashboards
- `COACH`: creates coaching plans, manages exercises, receives engagement notifications, and supports patient progress
- `ADMIN`: supervises platform content, users, approvals, and dashboard metrics

## Key Features

- Role-based user journeys with dedicated dashboards and route protection
- Session scheduling with conflict detection and status automation
- AI-assisted mood analysis, therapist matching, and behavioral insights
- Journaling with PDF/email insight export and crisis-aware checks
- Coaching plans with AI generation, summaries, favorites, and analytics
- Self-help content curation with recommendations and moderation signals
- Quiz-based reflection workflows with social and recommendation features
- Community rooms powered by WorkAdventure
- Push, email, and reminder workflows across the care journey
- Admin tooling for operational visibility and user governance

## Technical Stack

- PHP 8.1+
- Symfony 6.4
- Doctrine ORM 3
- Doctrine Migrations
- Twig
- Symfony Forms and Validator
- Symfony Security
- Symfony Mailer and Notifier
- Symfony Messenger
- Symfony AssetMapper and Importmap
- Stimulus and Turbo
- Chart.js via Symfony UX
- MySQL or any Doctrine-compatible relational database

## Symfony Bundles and Libraries

### Core Symfony Bundles

- `symfony/framework-bundle`
- `symfony/twig-bundle`
- `symfony/security-bundle`
- `symfony/stimulus-bundle`
- `symfony/ux-turbo`
- `symfony/ux-chartjs`
- `symfony/ux-autocomplete`
- `symfony/monolog-bundle`

### Data and Persistence

- `doctrine/doctrine-bundle`
- `doctrine/doctrine-migrations-bundle`
- `doctrine/orm`

### File, Media, and Presentation

- `vich/uploader-bundle`
- `dompdf/dompdf`
- `endroid/qr-code`
- `endroid/qr-code-bundle`
- `twig/extra-bundle`

### UI and Productivity

- `knplabs/knp-paginator-bundle`
- `symfony/asset-mapper`
- `symfony/web-link`

### Dev and Quality Tooling

- `phpunit/phpunit`
- `symfony/phpunit-bridge`
- `phpstan/phpstan`
- `phpstan/phpstan-doctrine`
- `phpstan/phpstan-symfony`
- `ahmed-bhs/doctrine-doctor`
- `symfony/web-profiler-bundle`
- `symfony/debug-bundle`
- `symfony/maker-bundle`

## Project Structure

```text
mindnest_symfony123/
├── assets/                 Frontend entrypoints, styles, Stimulus controllers
├── config/                 Symfony packages, routes, services, bundle config
├── docs/                   Internal project notes and setup documentation
├── migrations/             Doctrine migration history
├── public/                 Front controller and uploaded assets
├── scripts/                Local utility scripts
├── src/
│   ├── Command/            Console commands for reminders, automation, seeding
│   ├── Controller/         Front office, back office, auth, room, PDF, session flows
│   ├── Entity/             Domain models
│   ├── Exception/          Domain-specific exceptions
│   ├── Form/               Symfony form types
│   ├── Message/            Messenger messages
│   ├── MessageHandler/     Async handlers
│   ├── Repository/         Doctrine repositories
│   ├── Service/            Business logic and integrations
│   └── Twig/               Custom Twig extensions
├── templates/              Twig templates for front office, back office, emails, PDFs
├── tests/                  PHPUnit tests, focused heavily on services
└── translations/           Translation resources
```

## Architecture Notes

The application follows a conventional Symfony layered structure:

- `Controller` classes orchestrate requests and responses.
- `Form` classes define structured input handling and validation.
- `Entity` and `Repository` classes model and retrieve domain data.
- `Service` classes hold reusable business logic and external integration code.
- `Twig` templates power both front-office and back-office interfaces.
- `Command` and `Messenger` components support background tasks and automation.

This separation keeps domain behavior easier to test and makes the codebase more maintainable as the platform grows.

## AI and External Integrations

MindNest integrates multiple AI and external-service touchpoints across the platform:

- OpenAI for coaching plan generation, summaries, recommendations, and selected content/profile insight features
- Configurable AI provider support for journal analysis with Gemini, Anthropic, Ollama, and OpenAI-related flows
- Abstract API for email validation
- Have I Been Pwned checks for password safety
- Google OAuth for authentication
- Stripe Identity for professional-account verification
- WorkAdventure for virtual community and waiting-room experiences
- ExchangeRate and APILayer-powered service integrations for pricing and sentiment-related workflows
- YouTube metadata enrichment for content entries
- Giphy search for quiz discussion messaging
- Audio transcription endpoint support for journal voice input
- Ntfy-based push notifications

Some integrations are optional and degrade gracefully when not configured.

## Background Jobs and Automation

The codebase includes background and scheduled workflow support through Symfony Messenger and console commands.

### Messenger

- Async transport configured for application messages
- Dedicated automation message for session status processing

### Available Console Commands

- `php bin/console app:session:reminders`
- `php bin/console app:check-daily-streaks`
- `php bin/console app:session:auto-cancel`
- `php bin/console app:content:refresh-ai`
- `php bin/console app:content:seed-internet`

For async processing, run:

```bash
php bin/console messenger:consume async -vv
```

## Installation

### Prerequisites

- PHP 8.1 or newer
- Composer
- A relational database supported by Doctrine
- Symfony CLI optional but recommended

### 1. Clone the repository

```bash
git clone <your-repository-url>
cd mindnest_symfony123
```

### 2. Install PHP dependencies

```bash
composer install
```

### 3. Configure environment variables

Create your local environment configuration and update the required values:

```bash
cp .env .env.local
```

Do not commit real secrets. Replace API keys, DSNs, and tokens with your own local or deployment values.

### 4. Create the database and run migrations

```bash
php bin/console doctrine:database:create
php bin/console doctrine:migrations:migrate
```

### 5. Install frontend importmap assets if needed

```bash
php bin/console importmap:install
```

## Environment Configuration

The project uses a mix of required and optional environment variables. At minimum, plan for the following categories:

### Application and Database

- `APP_ENV`
- `APP_SECRET`
- `DATABASE_URL`
- `APP_BASE_URL`

### Email and Notifications

- `MAILER_DSN`
- `MAILER_FROM`
- `MAILER_FROM_NAME`
- `EMAIL_NOTIFICATIONS_ENABLED`
- `NTFY_ENABLED`

### AI Services

- `OPENAI_API_KEY`
- `OPENAI_MODEL`
- `AI_PROVIDER`
- `ANTHROPIC_API_KEY` optional
- `GEMINI_API_KEY` optional
- `GEMINI_BASE_URL` optional
- `GEMINI_MODEL` optional
- `OLLAMA_BASE_URL` optional
- `OLLAMA_MODEL` optional

### Journal and Content Integrations

- `TRANSCRIPTION_API_BASE_URL`
- `TRANSCRIPTION_API_KEY`
- `TRANSCRIPTION_MODEL`
- `YOUTUBE_API_KEY`
- `GIPHY_API_KEY`

### Security and Identity

- `ABSTRACT_API_KEY`
- `GOOGLE_CLIENT_ID`
- `GOOGLE_CLIENT_SECRET`
- `GOOGLE_REDIRECT_URI`
- `STRIPE_SECRET_KEY`
- `STRIPE_WEBHOOK_SECRET`

### Rooms and Real-Time Community Experience

- `WORKADVENTURE_API_TOKEN`
- `WORKADVENTURE_ORG_SLUG`
- `WORKADVENTURE_WORLD_SLUG`
- `WORKADVENTURE_MAP_STORAGE_BASE`
- `WORKADVENTURE_MAP_URL`
- `WORKADVENTURE_FALLBACK_PLAY_URL`
- `WORKADVENTURE_PLAY_BASE_URL`

### Utility Services

- `EXCHANGERATE_API_KEY`
- `APILAYER_API_KEY`
- `MESSENGER_TRANSPORT_DSN`

## Running the Project

You can run the application with Symfony CLI:

```bash
symfony server:start
```

Or with PHP's built-in server:

```bash
php -S 127.0.0.1:8000 -t public
```

Then open:

```text
http://127.0.0.1:8000
```

## Testing and Quality

The repository already includes automated tests focused mainly on the service layer, including areas such as:

- AI journal analysis
- coaching advice, gamification, quotes, and translations
- content AI and recommendation logic
- crisis support and sentiment analysis
- dynamic room token and registry behavior
- email validation and Google auth helpers
- quiz insights and book recommendation flows
- reminder and session automation helpers
- user profile completion and exercise progress

### Run the test suite

```bash
php bin/phpunit
```

### Run static analysis

```bash
vendor/bin/phpstan analyse
```

### Doctrine health checks

The project includes Doctrine Doctor in dev/test dependencies for schema and mapping sanity checks.

## Security Notes

- Login attempts are rate-limited.
- Password flows include breach-awareness checks.
- Sensitive actions use CSRF validation.
- Role-based access is enforced across patient, therapist, coach, and admin experiences.
- Professional account activation is gated by approval and identity verification workflows.
- Dynamic room access uses signed short-lived tokens.

Because the application deals with mental-health-adjacent workflows, production deployment should also include strong secret management, HTTPS, secure mail configuration, and privacy-conscious logging policies.

## Future Improvements

Potential next steps for MindNest include:

- stronger real-time features for collaborative sessions,
- richer analytics dashboards for therapists and coaches,
- improved observability for async jobs and notifications,
- deeper accessibility and localization coverage,
- deployment guides for staging and production,
- stricter secrets handling and environment standardization.

## License

This project is currently marked as `proprietary` in `composer.json`.
