/**
 * Mirrors updated PHP RuleBased analyzer + RecommendationEngine.
 * Usage: node tests/run-scenarios.mjs
 */

const plans = {
  starter: { name: 'Starter', price: 750, hours: 24 },
  basic: { name: 'Basic', price: 1900, hours: 40 },
  standard: { name: 'Standard', price: 3200, hours: 60 },
  premium: { name: 'Premium', price: 4800, hours: 100 },
  enterprise: { name: 'Enterprise', price: null, hours: null },
};

function detectConcepts(text) {
  const patterns = {
    crm: ['crm', 'sales pipeline', 'sales process'],
    books: ['books', 'accounting', 'invoicing'],
    creator: ['creator', 'custom app', 'custom application'],
    desk: ['desk', 'helpdesk', 'ticketing'],
    campaigns: ['campaigns', 'email marketing'],
    zoho_one: ['zoho one', 'multiple zoho', 'zoho ecosystem'],
    automation: ['automat', 'workflow'],
    deluge: ['deluge', 'custom function'],
    integration: ['integrat', 'api', 'webhook'],
    migration: ['migrat', 'data import'],
    website: ['website', 'ecommerce', 'e-commerce', 'wordpress', 'shopify'],
    messaging: ['whatsapp', 'sms'],
    reporting: ['report', 'dashboard', 'analytics'],
    portal: ['portal'],
    multi_department: ['multiple department', 'multi department', 'company-wide', 'company wide'],
    implementation: ['implement', 'setup', 'set up', 'onboard'],
    support: ['ongoing support', 'maintenance'],
    custom_development: ['custom develop', 'build an app'],
  };
  const found = {};
  for (const [key, list] of Object.entries(patterns)) {
    for (const p of list) {
      if (text.includes(p)) {
        found[key] = true;
        break;
      }
    }
  }
  return found;
}

function analyze(input) {
  const text = String(input.requirements || '').toLowerCase();
  const detected = detectConcepts(text);
  let score = 10;
  let hours = 16;
  const signals = [];
  const apps = [];

  const hasAppAnswers = Array.isArray(input.applications) && input.applications.length;
  const hasCustom = !!input.customization;
  const hasInteg = Object.prototype.hasOwnProperty.call(input, 'integration') && input.integration !== null && input.integration !== '';
  const hasUsers = !!input.users;

  if (hasAppAnswers) {
    const map = {
      crm: [6, 6, 'CRM customization'],
      books: [7, 8, 'Zoho Books'],
      creator: [14, 16, 'Custom application'],
      desk: [6, 7, 'Zoho Desk'],
      campaigns: [5, 5, 'Campaigns'],
      zoho_one: [16, 18, 'Zoho One'],
      other: [4, 4, 'Additional Zoho apps'],
    };
    let counted = 0;
    for (const app of input.applications) {
      if (app === 'not_sure') {
        score += 3;
        hours += 3;
        continue;
      }
      if (map[app]) {
        score += map[app][0];
        hours += map[app][1];
        apps.push(app);
        signals.push(map[app][2]);
        counted++;
      }
    }
    if (counted >= 3) {
      score += 8;
      hours += 8;
      signals.push('Multiple Zoho applications');
    }
  } else {
    const map = {
      crm: [6, 6, 'crm', 'CRM customization'],
      books: [7, 8, 'books', 'Zoho Books'],
      creator: [14, 16, 'creator', 'Custom application'],
      desk: [6, 7, 'desk', 'Zoho Desk'],
      campaigns: [5, 5, 'campaigns', 'Campaigns'],
      zoho_one: [16, 18, 'zoho_one', 'Zoho One'],
    };
    let count = 0;
    for (const [key, row] of Object.entries(map)) {
      if (detected[key]) {
        score += row[0];
        hours += row[1];
        apps.push(row[2]);
        signals.push(row[3]);
        count++;
      }
    }
    if (count >= 3) {
      score += 8;
      hours += 8;
      signals.push('Multiple Zoho applications');
    }
  }

  if (hasCustom) {
    const map = {
      configuration: [4, 4, 'Configuration and setup'],
      automation: [8, 8, 'Automation'],
      deluge: [14, 14, 'Deluge / custom functions'],
      integrations: [12, 12, 'Advanced integrations'],
      custom_app: [16, 18, 'Custom application development'],
      not_sure: [5, 5, 'Consultation scoping'],
    };
    const m = map[input.customization];
    if (m) {
      score += m[0];
      hours += m[1];
      signals.push(m[2]);
    }
  } else if (detected.deluge || detected.custom_development) {
    score += 14;
    hours += 14;
    signals.push(detected.deluge ? 'Deluge / custom functions' : 'Custom development');
  } else if (detected.automation) {
    score += 8;
    hours += 8;
    signals.push('Automation');
  } else if (detected.implementation) {
    score += 4;
    hours += 4;
    signals.push('Configuration and setup');
  }

  if (hasInteg) {
    if (input.integration === true || input.integration === 'yes') {
      score += 10;
      hours += 10;
      signals.push('Integration');
      if (detected.website) {
        hours += 4;
        score += 3;
        signals.push('Website connection');
      }
      if (detected.messaging) {
        hours += 3;
        score += 3;
        signals.push('Messaging integration');
      }
    } else if (input.integration === 'not_sure') {
      score += 3;
      hours += 3;
    }
  } else {
    if (detected.integration) {
      score += 10;
      hours += 10;
      signals.push('API integration');
    }
    if (detected.website) {
      score += 5;
      hours += 5;
      signals.push('Website connection');
    }
    if (detected.messaging) {
      score += 5;
      hours += 4;
      signals.push('Messaging integration');
    }
  }

  if (detected.migration) {
    score += 10;
    hours += 12;
    signals.push('Data migration');
  }
  if (detected.reporting) {
    score += 4;
    hours += 4;
    signals.push('Reporting & analytics');
  }
  if (detected.portal) {
    score += 10;
    hours += 10;
    signals.push('Portal development');
  }
  if (detected.multi_department) {
    score += 12;
    hours += 14;
    signals.push('Multi-department rollout');
  }
  if (detected.implementation && (detected.zoho_one || apps.length >= 2 || (hasAppAnswers && input.applications.length >= 2))) {
    score += 6;
    hours += 8;
    signals.push('Implementation');
  }
  if (detected.support) {
    score += 3;
    hours += 4;
    signals.push('Ongoing support');
  }

  if (hasUsers) {
    const map = {
      '1-5': [0, 0],
      '6-20': [3, 3],
      '21-50': [6, 6],
      '51-100': [10, 10],
      '100+': [14, 14],
    };
    if (map[input.users]) {
      score += map[input.users][0];
      hours += map[input.users][1];
      if (['51-100', '100+'].includes(input.users)) signals.push('Larger user base');
    }
  }

  return {
    complexity_score: Math.round(score),
    estimated_hours: Math.max(12, Math.round(hours)),
    signals: [...new Set(signals)],
  };
}

function mapHoursToPlan(hours, score) {
  const { starter, basic, standard, premium } = plans;
  if (hours > premium.hours || score >= 110) return 'enterprise';
  if (hours <= starter.hours && score < 35) return 'starter';
  if (hours <= basic.hours && score < 55) return 'basic';
  if (hours <= standard.hours && score < 80) return 'standard';
  if (hours <= premium.hours) return 'premium';
  return 'enterprise';
}

const scenarios = {
  A: {
    label: 'Basic CRM configuration',
    input: {
      requirements: 'I just need help configuring Zoho CRM and basic workflows.',
      applications: ['crm'],
      customization: 'configuration',
      integration: false,
      users: '1-5',
    },
    expect: ['starter', 'basic'],
  },
  B: {
    label: 'CRM customization + website integration',
    input: {
      requirements: 'We need CRM customization, automation and integration with our website.',
      applications: ['crm'],
      customization: 'automation',
      integration: true,
      users: '6-20',
    },
    expect: ['basic', 'standard'],
  },
  C: {
    label: 'Multi-app Deluge + APIs',
    input: {
      requirements: 'We use CRM, Books and Creator and need Deluge automation and several APIs.',
      applications: ['crm', 'books', 'creator'],
      customization: 'deluge',
      integration: true,
      users: '21-50',
    },
    expect: ['standard', 'premium'],
  },
  D: {
    label: 'Zoho One multi-department custom apps',
    input: {
      requirements:
        'We need a complete Zoho One implementation across multiple departments with custom applications and complex integrations.',
      applications: ['zoho_one'],
      customization: 'custom_app',
      integration: true,
      users: '100+',
    },
    expect: ['premium', 'enterprise'],
  },
};

let passed = 0;
let failed = 0;
console.log('Zenith Zoho Calculator — scenario tests');
console.log('-'.repeat(56));

for (const [id, scenario] of Object.entries(scenarios)) {
  const analysis = analyze(scenario.input);
  const plan = mapHoursToPlan(analysis.estimated_hours, analysis.complexity_score);
  const ok = scenario.expect.includes(plan);
  console.log(
    `[${ok ? 'PASS' : 'FAIL'}] Scenario ${id} — ${scenario.label}\n` +
      `  plan=${plan} (expected ${scenario.expect.join('|')}) hours=${analysis.estimated_hours} score=${analysis.complexity_score}\n` +
      `  signals: ${analysis.signals.join(', ')}`
  );
  if (ok) passed++;
  else failed++;
}

console.log('-'.repeat(56));
console.log(`Passed: ${passed}  Failed: ${failed}`);
process.exit(failed ? 1 : 0);
