# Zenith Zoho Tools

WordPress plugin bundling interactive Zoho tools for Zenith Innovations:

| Tool | Shortcode |
| --- | --- |
| Consultation Calculator | `[zenith_zoho_calculator]` |
| Zoho Health Check | `[zenith_zoho_health_check]` |
| Zoho Automation Opportunity Finder | `[zenith_zoho_automation_finder]` |
| Zoho Integration Finder | `[zenith_zoho_integration_finder]` |
| Zoho Agent MCP Setup Planner | `[zenith_zoho_agent_mcp_planner]` |

Shared: Zenith styling tokens, booking URL, plans config, REST namespace `zenith/v1`, analytics hooks, admin settings.

---

## Installation

1. Copy **this folder** (`zenith-zoho-tools`) into `wp-content/plugins/`:

   ```bash
   cp -R plugins/zenith-zoho-tools /path/to/wordpress/wp-content/plugins/
   ```

2. Activate **Zenith Zoho Tools** (replaces the older single-purpose “Zenith Zoho Calculator” plugin if you had it).
3. Configure **Settings → Zenith Zoho Tools**.
4. Place shortcodes via Elementor Shortcode widgets (do not edit Elementor JSON).

### Migrating from Zenith Zoho Calculator

On activation, booking URL / plans / enable flags are migrated from the legacy option `zenith_zoho_calculator_settings` when present. Deactivate/remove the old plugin folder if it still exists.

---

## Shortcodes

### Consultation Calculator

```text
[zenith_zoho_calculator]
```

**Elementor placement:** Zoho Consultancy Plans page — after intro content, before pricing cards.

### Zoho Health Check

```text
[zenith_zoho_health_check]
```

**Elementor placement (any of):**

- Dedicated page `/zoho-health-check/`
- Zoho consultancy / landing pages
- Alongside explanatory SEO content (tool supplements copy; does not replace it)

Steps:

1. Elementor → Shortcode widget
2. Insert `[zenith_zoho_health_check]`
3. Preview desktop / tablet / mobile → Publish

Suggested dedicated page SEO:

- Title: `Zoho Health Check | Assess Your Zoho Setup | Zenith Innovations`
- H1: `How Healthy Is Your Zoho Setup?`

### Zoho Automation Opportunity Finder

```text
[zenith_zoho_automation_finder]
```

For the dedicated page, include the supporting guide:

```text
[zenith_zoho_automation_finder show_guide="1"]
```

**Elementor placement:**

1. Create a WordPress page with slug `zoho-automation-finder` (do not edit other Elementor pages).
2. Set the page title to `Zoho Automation Finder | Find Processes to Automate | Zenith Innovations`.
3. Add an Elementor heading (H1): `What Could You Automate With Zoho?`
4. Add an Elementor Shortcode widget and insert the shortcode above.
5. Preview at desktop, tablet, and mobile, then publish.

The same shortcode can be embedded on other relevant pages. Use it without `show_guide` when the page already has its own copy.

Suggested H1 for the dedicated page: `What Could You Automate With Zoho?`

---

## REST API

### `POST /wp-json/zenith/v1/zoho-estimate`

Consultation Calculator (unchanged contract). See calculator flow docs below.

### `POST /wp-json/zenith/v1/zoho-health-check`

**Request**

```json
{
  "products": ["crm", "books"],
  "duration": "1_3_years",
  "crm_usage": "mostly",
  "automation": "some",
  "data_quality": "some_concerns",
  "integrations": "some",
  "reporting": "limited",
  "adoption": "varies",
  "challenge": "automation",
  "challenge_details": "We manually assign leads and create follow-up tasks."
}
```

**Response**

```json
{
  "health_level": "needs_attention",
  "health_label": "Needs Attention",
  "summary": "...",
  "dimensions": {
    "configuration": 72,
    "automation": 48,
    "data_quality": 65,
    "integrations": 51,
    "reporting": 70,
    "adoption": 55,
    "scalability": 68
  },
  "dimension_labels": { "automation": "Needs Attention" },
  "opportunities": [
    {
      "key": "automation",
      "title": "Improve automation",
      "description": "...",
      "recommendation": "..."
    }
  ],
  "recommended_services": ["Zoho Consultancy", "Zoho CRM Automation"],
  "disclaimer": "This is an indicative assessment based on your answers, not a technical audit of your Zoho environment.",
  "indicative": true
}
```

Optional `phase: "questions"` returns an adaptive question list after products are known.

---

## Health Check scoring

Deterministic only — no AI in v1.

Dimensions (0–100): `configuration`, `automation`, `data_quality`, `integrations`, `reporting`, `adoption`, `scalability`.

Levels (consultative language):

| Level | Meaning |
| --- | --- |
| Strong | Generally well established |
| Stable | Functional with opportunities |
| Needs Attention | Several areas could benefit |
| Priority Review | Multiple areas may need a structured review |

Scoring tables live in `Zenith_Rule_Based_Health_Check_Analyzer::scoring_config()`.

Abstraction for later AI enrichment (not pricing/scoring override):

- `Zenith_Health_Check_Analyzer_Interface`
- `Zenith_Rule_Based_Health_Check_Analyzer` (current)
- Future: `AIHealthCheckAnalyzer` via filter `zenith_zoho_health_check_analyzer`

---

## Automation Finder REST API

### `POST /wp-json/zenith/v1/zoho-automation-finder`

Public. Descriptions are validated and not stored. More than 30 requests from the same IP in 10 minutes returns `429`.

A description on its own (`phase: "describe"`) returns clarification questions. A payload that already includes frequency, people, time, and existing automation returns opportunities. Booking links stay on the existing Zoho Bookings URL with no extra query parameters.

**Request**

```json
{
  "description": "When a new lead comes in, someone assigns it manually and creates a follow-up task.",
  "products": ["crm"],
  "frequency": "daily",
  "people": "6-20",
  "time_per_occurrence": "5-15",
  "existing_automation": "mostly_manual"
}
```

**Response**

```json
{
  "needs_clarification": false,
  "opportunities": [
    {
      "category": "lead_management",
      "title": "Lead Assignment",
      "current_process": "Someone manually reviews incoming leads and assigns them to a salesperson.",
      "process_basis": "detected",
      "possible_trigger": "New lead created",
      "trigger_basis": "inferred",
      "potential_approach": ["Zoho CRM Assignment Rules", "Workflow"],
      "potential_benefit": "Reduce repetitive manual assignment.",
      "complexity": "low",
      "confidence": "high",
      "opportunity_level": "high",
      "level_label": "High opportunity"
    }
  ],
  "estimated_monthly_manual_hours": {
    "min": 11,
    "max": 110,
    "label": "Indicative estimate based on the information provided."
  },
  "recommended_services": ["Zoho CRM Automation"]
}
```

The numeric 0–100 score is not returned. `process_basis: detected` is drawn from the description. `trigger_basis: inferred` must be shown as a possibility, not as a fact.

If the description is only “we want to automate everything”, the response has `needs_clarification: true`, no opportunities, and a `process_focus` question.

---

## Automation detection rules

`Zenith_Rule_Based_Automation_Analyzer` is the current `Zenith_Automation_Analyzer_Interface`. Swap a future AI extractor in with the `zenith_zoho_automation_analyzer` filter. The AI may later extract trigger, conditions, actions, and apps; this release does not call an AI API. Anything an AI proposes should still pass through deterministic validation before it is shown.

Rules match concepts (lead, assign, invoice, books, export, excel, report, sync, email, task, and the rest of the catalog in the analyzer). More specific rules hide generic leftovers. At most four opportunities are shown. Low-confidence items are hidden when a clearer one exists; a lone low-confidence item is phrased “This may be worth reviewing.”

| Input idea | Opportunity | Likely approach |
| --- | --- | --- |
| Manual lead assignment | Lead Assignment | Assignment Rules, Workflow. Deluge only if assignment depends on custom logic |
| Invoice after a deal closes, especially in Books | CRM → Books | Workflow, Books integration, Deluge if several steps must run together |
| Friday CRM export to Excel | Scheduled Reporting | Scheduled CRM report, Zoho Analytics |
| Copying data between CRM and another system | Data Synchronization | Zoho Flow, API Integration |
| “Automate everything” | None | Ask which process to look at first |

Clarification questions are added only when they change the approach: invoice system, lead assignment method, or which systems are being copied between.

---

## Automation scoring

Internal score 0–100. Not shown to visitors.

| Factor | What it changes |
| --- | --- |
| Frequency | Several times a day scores higher than monthly or occasional |
| Time each time | Longer manual steps score higher |
| People involved | More people indicates more process impact. It is not a price |
| Existing automation | Completely manual scores higher. Fully automated is forced to Low opportunity |
| Cross-system work | Sync, finance handoff, and integrations add weight |
| Repetition | Daily and multi-times frequencies add a small bonus |

Thresholds (Settings → Zenith Zoho Tools):

- Moderate opportunity: 40
- High opportunity: 65
- Below that: Low opportunity

These labels describe apparent automation opportunity, not quality.

### Workload assumptions

Shown only when frequency, time, and people are all known. Labelled “Indicative estimate based on the information provided.”

```php
$frequency_assumptions = array(
    'daily'   => 22,    // working days / month
    'weekly'  => 4.33,  // occurrences / month
    'monthly' => 1,
);
```

“Several times a day” defaults to 3 per working day. “Several times a week” defaults to 3 per week. “Occasionally” defaults to 1 per month. “More than 1 hour” uses 60–90 minutes. “50+” people uses 50–80. All of these are editable in settings. The result states the assumption that was used.

Monthly hours = occurrences × minutes × people ÷ 60, as a min–max range from the selected bands.

---

## Recommendation mapping

Only these Zenith services are recommended:

| Signal | Service |
| --- | --- |
| CRM workflow, assignment, tasks, email | Zoho CRM Automation |
| Custom logic | Zoho Deluge Development |
| External system or webhook | Zoho API Integration |
| Zoho-to-Zoho movement, including CRM → Books | Zoho Integration |
| Multiple Zoho apps or Zoho One | Zoho One Automation |
| Custom app | Zoho Creator Development |
| Reports and spreadsheet exports | Zoho Analytics / Reporting |
| Desk-only or unmatched process | Zoho Consultancy |

Approaches are labelled “Potential approach”. The tool does not say a method is definitely required.

---

## Zoho Agent MCP Setup Planner

Shortcode: `[zenith_zoho_agent_mcp_planner]`

Recommended page: `/zoho-agent-mcp-planner/` via an Elementor Shortcode widget. Do not edit Elementor JSON.

1. Create a WordPress page with slug `zoho-agent-mcp-planner`.
2. Set the page title to `Zoho Agent MCP Setup Planner | Plan a Secure MCP Configuration | Zenith Innovations`.
3. Add an Elementor Shortcode widget and insert `[zenith_zoho_agent_mcp_planner]`.
4. Preview at 320, 375, 768, 1024, and 1440 pixels, then publish.

REST: `POST /wp-json/zenith/v1/zoho-agent-mcp-planner`

The visitor describes what the Zoho Agent should do. A rule-based analyzer (`Zenith_Rule_Based_Zoho_Agent_Mcp_Analyzer`, alias `RuleBasedZohoAgentMcpAnalyzer`) maps capabilities, Zoho systems, conceptual MCP tools, permissions, and security controls. It does not deploy an MCP server, call customer endpoints, or accept credentials. Numeric scores are not returned. A future `AiZohoAgentMcpAnalyzer` can replace the rule engine through the `zenith_zoho_agent_mcp_analyzer` filter without changing the REST contract.

Suggested H1: `Plan a Secure MCP Setup for Your Zoho Agent`

---

## Integration Finder

Shortcode: `[zenith_zoho_integration_finder]`

Recommended page: `/zoho-integration-finder/` via an Elementor Shortcode widget. Do not edit Elementor JSON.

REST: `POST /wp-json/zenith/v1/zoho-integration-finder`

The visitor describes the process in plain language. A rule-based analyzer (`Zenith_Rule_Based_Integration_Analyzer`, alias `RuleBasedIntegrationAnalyzer`) detects systems, data, direction, and trigger, then asks only the follow-up questions that are still unknown. The response is an indicative assessment: systems, data flow, complexity band, potential approaches, and discovery questions. Numeric scores are not returned.

Booking uses the existing Zoho Bookings URL. The tool does not fetch URLs from the description.

---

## Configuration

**Settings → Zenith Zoho Tools**

- Booking URL (Zoho Bookings)
- Consultancy plans URL
- Enable/disable each tool
- Per-tool analytics event prefix
- Plan prices/hours (Calculator)
- Automation Finder workload assumptions and opportunity thresholds

Default booking URL (from live site):

`https://zenovate-automations.zohobookings.com/#/4202663000002956036`

---

## Analytics

| Tool | Events |
| --- | --- |
| Calculator | `zoho_calculator_started`, `_question_answered`, `_completed`, `_result_viewed`, `_booking_clicked` |
| Health Check | `zoho_health_check_started`, `_question_answered`, `_completed`, `_result_viewed`, `_booking_clicked` |
| Automation Finder | `zoho_automation_finder_started`, `zoho_automation_finder_question_answered`, `zoho_automation_finder_completed`, `zoho_automation_opportunity_detected`, `zoho_automation_finder_booking_clicked` |
| Integration Finder | `zoho_integration_finder_started`, `zoho_integration_finder_question_answered`, `zoho_integration_finder_completed`, `zoho_integration_opportunity_detected`, `zoho_integration_finder_booking_clicked`, `zoho_integration_finder_example_clicked`, `zoho_integration_finder_restarted` |
| Agent MCP Planner | `zoho_agent_mcp_planner_started`, `zoho_agent_mcp_planner_question_answered`, `zoho_agent_mcp_planner_completed`, `zoho_agent_mcp_planner_high_risk_detected`, `zoho_agent_mcp_planner_booking_clicked`, `zoho_agent_mcp_planner_example_clicked`, `zoho_agent_mcp_planner_restarted` |

Uses existing `gtag` / `dataLayer` when present; safe no-op otherwise.

---

## Architecture

```text
zenith-zoho-tools/
├── zenith-zoho-tools.php
├── includes/
│   ├── class-plugin.php
│   ├── class-rest-api.php
│   ├── class-admin.php
│   ├── calculator/
│   ├── health-check/
│   ├── automation-finder/
│   ├── integration-finder/
│   └── agent-mcp-planner/
├── assets/
│   ├── css/shared.css | calculator.css | health-check.css | automation-finder.css | integration-finder.css | zoho-agent-mcp-planner.css
│   └── js/calculator.js | health-check.js | automation-finder.js | integration-finder.js | zoho-agent-mcp-planner.js
└── tests/
```

Assets load only when the corresponding shortcode is present (including Elementor shortcode widgets).

---

## Testing

```bash
node plugins/zenith-zoho-tools/tests/run-calculator-scenarios.mjs
node plugins/zenith-zoho-tools/tests/run-health-check-scenarios.mjs
php plugins/zenith-zoho-tools/tests/run-automation-finder-scenarios.php
php plugins/zenith-zoho-tools/tests/run-integration-finder-scenarios.php
php plugins/zenith-zoho-tools/tests/run-agent-mcp-planner-scenarios.php
```

### Health Check scenarios

| # | Case | Expected |
| --- | --- | --- |
| 1 | Healthy mature setup | Strong / Stable |
| 2 | Manual CRM | Needs Attention / Priority Review |
| 3 | Complex Zoho One | Needs Attention / Priority Review / Stable |
| 4 | Integration gap only | Top opportunity: Integrations |

### Automation Finder scenarios

| # | Input | Expected |
| --- | --- | --- |
| 1 | Manual website lead assignment | Lead Assignment, Assignment Rules / Workflow, high confidence |
| 2 | Invoice in Zoho Books after a deal closes | CRM → Books, Workflow / Deluge / integration, high confidence |
| 3 | Friday CRM export to Excel | Scheduled reporting, Analytics, medium or high confidence |
| 4 | Copying customer data to another system | Data synchronization, Zoho Flow / API, high confidence |
| 5 | “Automate everything” | No invented opportunities; ask which process to start with |

---

## Assumptions

- Visual tokens match the live Zenith consultancy plans page (brand `#A72049`, Jost / Open Sans, 12px cards, 5px buttons).
- Booking CTA uses the existing Zoho Bookings URL; no query params yet.
- Email capture after results is intentionally not implemented (abstraction deferred).
- AI is not required for Health Check scoring, the Automation Finder, the Integration Finder, or the Agent MCP Planner. The Integration Finder uses `Zenith_Integration_Analyzer_Interface`, and the MCP Planner uses `Zenith_Zoho_Agent_Mcp_Analyzer_Interface`, so a later AI analyzer can replace the rule engine without changing the frontend.
- The Automation Finder does not add booking query parameters. The link is the existing Zoho Bookings URL.
- The dedicated `/zoho-automation-finder/` page is created in WordPress/Elementor. The plugin does not publish that page on activation.
