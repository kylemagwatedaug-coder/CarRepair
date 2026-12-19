const TYPO_DOMAIN_MAP = {
  'mail.com': 'gmail.com',
  'gmal.com': 'gmail.com',
  'gmial.com': 'gmail.com',
  'gamil.com': 'gmail.com',
  'gnail.com': 'gmail.com',
  'gmaill.com': 'gmail.com',
  'gmail.con': 'gmail.com',
  'gmail.co': 'gmail.com',
  'gmail.cm': 'gmail.com',
  'gmail.om': 'gmail.com',
  'gmail.ph': 'gmail.com',
  'yaho.com': 'yahoo.com',
  'yhoo.com': 'yahoo.com',
  'yahooo.com': 'yahoo.com',
  'yahoo.con': 'yahoo.com',
  'yahoo.co': 'yahoo.com',
  'hotmal.com': 'hotmail.com',
  'hotmai.com': 'hotmail.com',
  'hotmail.con': 'hotmail.com',
  'outlok.com': 'outlook.com',
  'outlook.con': 'outlook.com',
  'iclod.com': 'icloud.com',
  'icloud.con': 'icloud.com',
}

/**
 * Suggest a corrected email address when the domain matches a common typo.
 */
export function getEmailSuggestion(rawEmail) {
  const value = String(rawEmail || '').trim()
  const atIndex = value.indexOf('@')
  if (atIndex <= 0) return null

  const localPart = value.slice(0, atIndex)
  const domainPart = value.slice(atIndex + 1).toLowerCase()
  const correctedDomain = TYPO_DOMAIN_MAP[domainPart]

  if (!correctedDomain) return null

  return {
    originalDomain: domainPart,
    suggestedDomain: correctedDomain,
    suggestedEmail: `${localPart}@${correctedDomain}`,
  }
}
