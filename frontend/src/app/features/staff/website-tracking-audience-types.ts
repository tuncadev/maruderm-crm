export interface WebsiteSocialVisit {
  site: string;
  sessions: number;
}

export interface WebsiteOrderCount {
  orders: number;
  completed: number;
}

export type WebsiteOrderStats = { state: 'unavailable' } | {
  state: 'available';
  buyers: {
    guest: WebsiteOrderCount;
    accountLinked: WebsiteOrderCount;
    unknown: WebsiteOrderCount;
    signedIn?: WebsiteOrderCount;
  };
  socials: readonly (WebsiteOrderCount & { site: string })[];
  attribution: { attributedOrders: number; unattributedOrders: number };
};
