# Product

<!-- impeccable:product-schema 1 -->

> Written 2026-11-17 from repository evidence (README, API, views) and the owner's
> approved redesign brief. Items marked *(inferred)* were not confirmed in an interview.

## Platform

web

## Users

French-speaking tennis followers who want to understand a match before or after it is
played: fans who watch ATP/WTA weekly, and people who bet or play fantasy and want a
reasoned read rather than a tip *(inferred from the paywall, the responsible-gaming
notice and the market-odds field)*. They mostly open the site on a phone, often just
before a match.

## Product Purpose

Tennly publishes, for each ATP/WTA match, the win probability of each player and the
factors behind it (Elo per surface, recent form, serve, return, head-to-head, fatigue…),
computed by its own model on the real match history. Success: a visitor understands why
one player is favoured, and trusts the number because the model's track record is public.

## Positioning

The model's past is public: `/fiabilite` compares every published probability with the
real result (accuracy per surface, calibration). When a factor has too small a sample,
it is not shown rather than filled with a neutral value.

## Operating Context

- Matches board (`/matchs`), match page with free preview and paid full analysis,
  players and competitions, tournament pages, tennis news digest, model reliability page.
- Free trial: one match per user is fully open (`freeSample`).
- Paid access through Whop/Stripe checkout; account page to cancel.
- Admin back-office (dashboard, matches, reviews, subscribers) used by the team only.

## Capabilities and Constraints

- Vue 3 + Vite SPA, Symfony/API Platform backend. Frontend redesigns must not touch
  backend logic or `.github/workflows`.
- All figures shown come from the API (`HomeStatsProvider`, `ModelReliabilityProvider`,
  `AdminDashboardProvider`); a figure that cannot be computed is `null` and must stay hidden.
- Data coverage: ATP history is deepest; WTA is covered too.

## Brand Commitments

- Name: Tennly. Logo: tennis-ball mark `frontend/public/logo-mark.png` (supplied by the CEO).
- Brand colours named by the owner: navy `#07152D`, white, lime `#B6FF27`, steel grey `#8290A8`.
- Copy in French, addressing the reader as « tu ».

## Evidence on Hand

- Real model statistics via the API (accuracy, calibration, matches analysed).
- Player photos (Wikipedia import), tournament logos under `frontend/public`, news from
  press RSS sources.
- No testimonials, user counts or press quotes exist: never fabricate them.

## Product Principles

1. Show the number, then the reason. A probability always comes with its factors.
2. The track record is part of the product, not a footnote.
3. Silence over invention: hide what the data cannot support.
4. A help to understand the game, never a promise of a result (responsible-gaming duty).

## Accessibility & Inclusion

WCAG 2.2 AA target *(inferred)*. Mobile-first reading; data must not rely on colour alone.
