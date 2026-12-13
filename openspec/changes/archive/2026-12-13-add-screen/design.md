# Design

## Context
The API is ready (`engineer-api`) and was built so that the screen calculates nothing. `frontend/` has React 19, TypeScript and Vite, and a placeholder. There is one engineer, one estimate and no login. The layout is not assessed, the work of the engineer is.

## Goals / Non-Goals

**Goals:**
- The whole way in the browser: messages, confirmation, act, statuses, price. Also without the model.
- What the engineer sees is what is sent.

**Non-Goals:**
- Phones, component libraries, a router, a state library.
- Calculations and rules of the server on the screen, also "for convenience".
- New endpoints and new rules of the server. Printing, export, pages of lists.

## Tabs

| Tab | What is there |
|---|---|
| Повідомлення | messages with proposals and all decisions; work by hand; "робіт немає" |
| Кошторис | lines with volumes, excess and price; totals of the estimate and of the acts |
| Акти | form of a new act; list; one act with its lines and buttons of statuses |
| Додаткові роботи | accepted extra works with notes |
| Чат і розбір | upload and its result; start of the extraction, number of messages not processed, runs with states and errors, messages of one run |

One page. The messages are first, because the engineer spends the time there; the chat is uploaded rarely, so its tab is at the right end. An empty list of messages leads to it. All tabs stay in the document and the inactive ones are hidden, so half-filled forms survive when the engineer looks at the estimate. An active run is visible in the name of the tab of the chat. The tab is kept in the hash of the address, so a reload stays on it.

## Is the data of the API enough?
Yes, with one addition: `GET /estimate` gets `rest_without_vat`, the total of the estimate minus the acts that are not cancelled. It is calculated in the same SQL query, in `numeric`. Other missing values are not shown instead of being calculated:

| Missing | What the screen does |
|---|---|
| Sum of an act before it is created | The form shows quantities and prices. The sums are in the created draft, which can be cancelled; its number is used up. |
| VAT in percent (`vat_rate` is "0.2") | The rate is shown as it comes, as in the example of the task. |
| Names of statuses and kinds | A list of texts on the screen. The rules are not repeated: buttons of an act come from `next_statuses`. An unknown code is shown as it is. |
| Warnings about counted forwards after a reload | They come only with the answer of the import. The screen keeps them until the next import or a reload. The server still asks when the original is confirmed. |

## Decisions

**A confirmation always sends the visible line and quantity.** An empty request would mean "what the server has now", and that may differ from an old page. A value that the proposal does not have is left out, and then the server asks to fill it in. A field that the engineer has cleared is sent as `""`, which the server refuses, so the quantity of the model can never replace it silently.

**Forms keep only what the engineer has changed.** Everything else comes from the latest lists. Otherwise a form that was open before a confirmation would send an old line or an old available quantity.

**Consents are collected in the body of the request.** `over_estimate` adds `acknowledged_excess`, `forward_counted` adds `separate_work`, and the same body is sent again. So the first consent survives the second question. A change in the form builds a new body without consents. A question is also dropped when the lists are read again after another action: the row may show another line by then. It is one pure function for `confirm` and for changed volume. Other refusals are only shown.

**After every action all lists are read again, also after a refusal or a lost connection.** A decision can change messages, the estimate and the form of an act together. A list of "what is affected" for each action would be one more thing to forget. If an older answer comes later than a newer one, it is ignored.

**One action at a time for the whole page.** All buttons are disabled until the action is finished and the lists are read. There is one engineer, and it protects from a double click and from a click on old data. Polling does not block the buttons.

**Questions are shown inside the page, not with `window.confirm`.** The engineer sees the proposal and the text of the server together, and the check in the browser is not blocked by a dialog. The screen asks before a rejection and before every change of the status of an act.

**Buttons are not hidden by rules of the server.** They depend only on the kind, the decision and the fields that the API gives. If an action is not possible, the server says why. A proposal of the kind `none` has no buttons.

**Quantities and money are strings everywhere.** The only change of an input: spaces around it are removed, and a comma becomes a point, because "35,5" is the usual way to write it here and the server refuses it. The check "is something available" compares the string with "0".

**Times are shown as they come.** The API gives the time of the object, and `Date` would move it into the time zone of the browser.

**A wrong quantity in an act is found by its place.** The server names `lines[1].qty`, the place in the request. Lines without a quantity are not sent, so the screen translates the place into the line and marks it.

**Polling: a request 2 seconds after the previous answer, while a run is queued or running.** The state comes from the list of runs, so it continues after a reload of the page. A failed request does not stop it.

**State: React hooks only.** One hook reads the lists, one executes actions. Five lists and one user do not need a library.

## Look
A plain working tool for an engineer, closer to a good spreadsheet than to a landing page. One small CSS file, no library and no web fonts.
- Light background, dark text, the system font, 15 px. Tables use the whole width, with thin lines between rows and a header that stays visible.
- Numbers are aligned to the right with digits of equal width, and the unit is next to the number.
- One calm blue for the main button of a row. Other buttons are plain with a border; rejection and cancellation have red text.
- Colour has a meaning and always comes with a word: yellow for "waits for a decision" and for the excess, green for confirmed and agreed, grey for rejected and cancelled, red for a refusal.
- Questions and refusals appear in the row where the engineer clicked.
- The look follows an HTML reference from the owner. The stylesheet starts from it. What differs:
  - "Виправити" stays visible next to "Підтвердити", only the rarer actions are under "Інші дії".
  - The excess is shown with the text of the server after the click. The reference shows "185 m after the confirmation", which the API does not give.
  - The excess is marked in the estimate and in the form of an act. The reason of the model, the source and another unit are shown at a proposal.
  - The list shows only what waits for a decision by default. A message that was decided stays until the filter is switched or the page is reloaded, so the engineer sees the result and can repair a mistake.
- No gradients, shadows, large rounded cards, icons, emoji, animations, tiles with big numbers or greetings. Texts are short and use the words of the engineer.

## Checks
- **Vitest for pure functions**, without a browser and without a library for components: bodies of requests, consents, the body of an act, marking of a wrong line, reading of refusals. This is where the screen could send a wrong quantity. It is one development dependency.
- The tests run in the stage `frontend` of the image, like the type check, so `docker compose up --build` fails with a broken screen. The task wants one command for tests: `backend-test` stays the command for the rules, and the README names both.
- **The whole way in the browser** on a working image in a separate project (`acts-e2e`, port 8099, no key, own database). The numbers are in `tasks.md`, calculated by hand or taken from `WholeWayTest`.
  Proposals of the model are put into this database with SQL from outside of the repository, so nothing is paid. Run states are checked in the same way.
- The other scenarios of `engineer-screen` have no automatic test. They are checked in the browser by the list in `tasks.md`. This is an exception from the rule "each scenario gets a test": the rules themselves are tested on the server.
- The real model is not asked in this stage. It is planned for the final run with the 20 messages.

## If the time runs out
The limit for the code and the checks is about 4 hours. Cut in this order:
1. The tab in the address.
2. The messages of one run: the reason is at the message anyway.
3. Texts of conflicts: only the ids stay.
4. Editing of a note: it can still be written when the extra work is accepted.

Anything cut from 2 on changes the spec and goes into the report. Not cut: messages, confirmation with both questions, work by hand, act, statuses, price, disabled buttons, texts of refusals.

## Risks / Trade-offs
- [The rest in money is not the price of the work that is left: after a change of a price or with volume above the estimate it differs, and it can be negative] → It is called "Залишок: кошторис мінус акти" and is only for information. What can be billed is shown by the available quantity of each line.
- [The screen sends something else than it shows] → Bodies are built by tested functions; in the browser the requests are compared with the page.
- [Components have no automatic tests] → A list of checks in the browser with expected numbers. Accepted, because the layout is not assessed and the server keeps the rules.
- [An extra work that was accepted by mistake cannot be rejected, a rule of the server] → It is accepted through a form with a separate button, not with one click. Extra works never get into acts. Goes into the report.
- [A connection is lost during an action, and the result is unknown] → The lists are read again before the next action. An act cannot take the same volume twice.
- [All messages are read again after every action] → Measured with 3000 messages that all wait for a decision, 3 proposals each: 2 seconds to open, 6 for a decision. Not noticeable with the chat of the task. A longer chat needs pages of the list.
- [Development with `npm run dev` would work with the database of the owner on port 8080] → The address of the API is a setting, and the separate project is used.
