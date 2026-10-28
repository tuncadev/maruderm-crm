// Fictional preview fixtures only. These do not read or change CRM users or permissions.
interface PreviewMember {
  name: string;
  initials: string;
  email: string;
}

interface PreviewTeam {
  id: string;
  initials: string;
  nameKey: 'productTeam' | 'storeTeam';
  descriptionKey: 'productDescription' | 'storeDescription';
  roleKey: 'rootRole' | 'adminRole';
  accessKey: 'fullAccess' | 'clientAccess';
  members: readonly PreviewMember[];
}

export const PREVIEW_TEAMS: readonly PreviewTeam[] = [
  {
    id: 'product', initials: 'PT', nameKey: 'productTeam',
    descriptionKey: 'productDescription', roleKey: 'rootRole', accessKey: 'fullAccess',
    members: [
      { name: 'Alex Morgan', initials: 'AM', email: 'alex@example.test' },
      { name: 'Jordan Lee', initials: 'JL', email: 'jordan@example.test' },
    ],
  },
  {
    id: 'store-administration', initials: 'SA', nameKey: 'storeTeam',
    descriptionKey: 'storeDescription', roleKey: 'adminRole', accessKey: 'clientAccess',
    members: [
      { name: 'Sofia Kovalenko', initials: 'SK', email: 'sofia@example.test' },
      { name: 'Deniz Kaya', initials: 'DK', email: 'deniz@example.test' },
    ],
  },
];
