export async function runAfterConsent(confirmConsent: () => boolean, request: () => Promise<void>): Promise<boolean> {
  if (!confirmConsent()) return false
  await request()
  return true
}

export function fillQuestion(target: { value: string }, question: string): void {
  target.value = question
}
