/**
 * Zoho Health Check scenario tests (mirrors PHP analyzer scoring).
 * Usage: node plugins/zenith-zoho-tools/tests/run-health-check-scenarios.mjs
 */

const scoring = {
  crm_usage: { very_well: 92, mostly: 72, partially: 45, poorly: 22 },
  automation: { highly_automated: 90, some: 68, basic: 48, mostly_manual: 24, not_sure: 50 },
  data_quality: { very_confident: 92, mostly: 72, some_concerns: 48, major_concerns: 22, not_sure: 52 },
  integrations: { everything: 94, most: 76, some: 55, manual_transfer: 28, none: 40, not_sure: 52 },
  reporting: { excellent: 94, good: 76, limited: 48, poor: 24, not_sure: 52 },
  adoption: { almost_everyone: 92, most: 74, varies: 50, many_avoid: 28, still_trying: 32 },
  duration: { getting_started: 55, lt_6_months: 58, '6_12_months': 65, '1_3_years': 72, '3_plus_years': 78 },
};

const challengePenalties = {
  automation: { automation: 12 },
  crm_config: { configuration: 14 },
  data_quality: { data_quality: 14 },
  integrations: { integrations: 14 },
  reporting: { reporting: 12 },
  adoption: { adoption: 12 },
  custom_dev: { configuration: 8, scalability: 10 },
  migration: { data_quality: 10, scalability: 8 },
  complexity: { scalability: 14, configuration: 8 },
};

function analyze(answers) {
  const dimensions = {
    configuration: 70,
    automation: 70,
    data_quality: 70,
    integrations: 70,
    reporting: 70,
    adoption: 70,
    scalability: 68,
  };

  const products = answers.products || [];
  const duration = answers.duration;
  if (scoring.duration[duration] != null) {
    const maturity = scoring.duration[duration];
    dimensions.scalability = Math.round((dimensions.scalability + maturity) / 2);
    if (['1_3_years', '3_plus_years'].includes(duration)) {
      dimensions.configuration = Math.min(100, dimensions.configuration + 3);
      dimensions.adoption = Math.min(100, dimensions.adoption + 3);
    } else if (['getting_started', 'lt_6_months'].includes(duration)) {
      dimensions.scalability = Math.max(0, dimensions.scalability - 4);
    }
  }

  if (answers.crm_usage && scoring.crm_usage[answers.crm_usage] != null) {
    dimensions.configuration = scoring.crm_usage[answers.crm_usage];
  }
  if (answers.automation && scoring.automation[answers.automation] != null) {
    dimensions.automation = scoring.automation[answers.automation];
  }
  if (answers.data_quality && scoring.data_quality[answers.data_quality] != null) {
    dimensions.data_quality = scoring.data_quality[answers.data_quality];
  }
  if (answers.integrations && scoring.integrations[answers.integrations] != null) {
    dimensions.integrations = scoring.integrations[answers.integrations];
  }
  if (answers.reporting && scoring.reporting[answers.reporting] != null) {
    dimensions.reporting = scoring.reporting[answers.reporting];
  }
  if (answers.adoption && scoring.adoption[answers.adoption] != null) {
    dimensions.adoption = scoring.adoption[answers.adoption];
  }

  const appCount = products.filter((p) => !['other', 'not_sure'].includes(p)).length;
  const hasOne = products.includes('zoho_one');
  if (hasOne || appCount >= 4) {
    const cross = Math.round((dimensions.automation + dimensions.integrations + dimensions.adoption) / 3);
    dimensions.scalability = Math.round((dimensions.scalability + cross) / 2);
    if (dimensions.automation < 60 || dimensions.integrations < 60) {
      dimensions.scalability = Math.max(0, dimensions.scalability - 8);
    }
  }

  const penalties = challengePenalties[answers.challenge] || {};
  for (const [dim, penalty] of Object.entries(penalties)) {
    if (dimensions[dim] != null) dimensions[dim] = Math.max(0, dimensions[dim] - penalty);
  }

  const values = Object.values(dimensions);
  const avg = values.reduce((a, b) => a + b, 0) / values.length;
  const low = values.filter((v) => v < 50).length;

  let health_level = 'needs_attention';
  if (avg >= 80 && low === 0) health_level = 'strong';
  else if (avg >= 68 && low <= 1) health_level = 'stable';
  else if (avg < 52 || low >= 3) health_level = 'priority_review';

  // Top opportunity = lowest dimension among focus set
  const focus = { ...dimensions };
  delete focus.scalability;
  const sorted = Object.entries(focus).sort((a, b) => a[1] - b[1]);
  const top = sorted.slice(0, 3).map(([k]) => k);

  return { health_level, dimensions, top, avg: Math.round(avg) };
}

const scenarios = {
  1: {
    label: 'Healthy mature setup',
    input: {
      products: ['crm', 'books', 'analytics'],
      duration: '3_plus_years',
      crm_usage: 'very_well',
      automation: 'highly_automated',
      data_quality: 'very_confident',
      integrations: 'everything',
      reporting: 'excellent',
      adoption: 'almost_everyone',
      challenge: 'not_sure',
    },
    expectLevels: ['strong', 'stable'],
  },
  2: {
    label: 'Manual CRM',
    input: {
      products: ['crm'],
      duration: 'lt_6_months',
      crm_usage: 'partially',
      automation: 'mostly_manual',
      data_quality: 'some_concerns',
      integrations: 'some',
      reporting: 'limited',
      adoption: 'varies',
      challenge: 'automation',
    },
    expectLevels: ['needs_attention', 'priority_review'],
    expectTopIncludes: ['automation', 'data_quality', 'adoption', 'configuration'],
  },
  3: {
    label: 'Complex Zoho One environment',
    input: {
      products: ['zoho_one', 'crm', 'books', 'creator', 'desk', 'campaigns'],
      duration: '1_3_years',
      crm_usage: 'mostly',
      automation: 'some',
      data_quality: 'mostly',
      integrations: 'some',
      reporting: 'limited',
      adoption: 'varies',
      challenge: 'complexity',
    },
    expectLevels: ['needs_attention', 'priority_review', 'stable'],
  },
  4: {
    label: 'Integration-heavy otherwise healthy',
    input: {
      products: ['crm', 'books'],
      duration: '1_3_years',
      crm_usage: 'very_well',
      automation: 'highly_automated',
      data_quality: 'very_confident',
      integrations: 'manual_transfer',
      reporting: 'good',
      adoption: 'most',
      challenge: 'integrations',
    },
    expectLevels: ['stable', 'needs_attention', 'strong'],
    expectTopFirst: 'integrations',
  },
};

let passed = 0;
let failed = 0;
console.log('Zenith Zoho Health Check — scenario tests');
console.log('-'.repeat(60));

for (const [id, scenario] of Object.entries(scenarios)) {
  const result = analyze(scenario.input);
  const levelOk = scenario.expectLevels.includes(result.health_level);
  let topOk = true;
  if (scenario.expectTopFirst) {
    topOk = result.top[0] === scenario.expectTopFirst;
  }
  if (scenario.expectTopIncludes) {
    topOk = result.top.some((t) => scenario.expectTopIncludes.includes(t));
  }
  const ok = levelOk && topOk;
  console.log(
    `[${ok ? 'PASS' : 'FAIL'}] Scenario ${id} — ${scenario.label}\n` +
      `  level=${result.health_level} (expected ${scenario.expectLevels.join('|')}) avg=${result.avg}\n` +
      `  top=${result.top.join(', ')}`
  );
  if (ok) passed++;
  else failed++;
}

console.log('-'.repeat(60));
console.log(`Passed: ${passed}  Failed: ${failed}`);
process.exit(failed ? 1 : 0);
