import React from 'react';
import { Card, CardContent, CardHeader } from './ui/card';
import { StarRating } from './StarRating';
import { Badge } from './ui/badge';
import { ExternalLink, Music } from 'lucide-react';

export interface Track {
  id: string;
  title: string;
  artist: string;
  url?: string;
  genre?: string;
  rating: number;
  ratingCount: number;
  userRating?: number;
}

interface TrackCardProps {
  track: Track;
  onRateTrack: (trackId: string, rating: number) => void;
}

export function TrackCard({ track, onRateTrack }: TrackCardProps) {
  const handleRatingChange = (rating: number) => {
    onRateTrack(track.id, rating);
  };

  return (
    <Card className="hover:shadow-md transition-shadow">
      <CardHeader className="pb-3">
        <div className="flex items-start justify-between">
          <div className="flex items-center gap-3 min-w-0 flex-1">
            <div className="flex-shrink-0 w-12 h-12 bg-gradient-to-br from-purple-500 to-pink-500 rounded-lg flex items-center justify-center">
              <Music className="w-6 h-6 text-white" />
            </div>
            <div className="min-w-0 flex-1">
              <h3 className="truncate">{track.title}</h3>
              <p className="text-muted-foreground truncate">{track.artist}</p>
            </div>
          </div>
          {track.url && (
            <a
              href={track.url}
              target="_blank"
              rel="noopener noreferrer"
              className="flex-shrink-0 p-2 hover:bg-accent rounded-md transition-colors"
            >
              <ExternalLink className="w-4 h-4" />
            </a>
          )}
        </div>
      </CardHeader>
      <CardContent className="pt-0">
        <div className="space-y-3">
          {track.genre && (
            <Badge variant="secondary" className="text-xs">
              {track.genre}
            </Badge>
          )}
          
          <div className="space-y-2">
            <div className="flex items-center justify-between">
              <span className="text-sm text-muted-foreground">Средняя оценка:</span>
              <div className="flex items-center gap-2">
                <StarRating rating={track.rating} readonly />
                <span className="text-sm text-muted-foreground">
                  ({track.ratingCount} {track.ratingCount === 1 ? 'оценка' : 'оценок'})
                </span>
              </div>
            </div>
            
            <div className="flex items-center justify-between">
              <span className="text-sm">Ваша оценка:</span>
              <StarRating
                rating={track.userRating || 0}
                onRatingChange={handleRatingChange}
              />
            </div>
          </div>
        </div>
      </CardContent>
    </Card>
  );
}