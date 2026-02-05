import React from 'react';
import { Card, CardContent, CardHeader } from './ui/card';
import { Badge } from './ui/badge';
import { Button } from './ui/button';
import { ExternalLink, Music, Calendar, Clock, Edit3, Star, Crown, Trophy } from 'lucide-react';
import { motion } from 'motion/react';

export interface DetailedRating {
  vibe: number;
  lyrics: number;
  mixing: number;
}

export interface StreamTrack {
  id: string;
  title: string;
  artist: string;
  url?: string;
  genre?: string;
  rating: number;
  detailedRating?: DetailedRating;
  addedAt: Date;
  duration?: string;
}

interface StreamTrackCardProps {
  track: StreamTrack;
  onEditRating: (track: StreamTrack) => void;
  rank?: number;
  index?: number;
}

export function StreamTrackCard({ track, onEditRating, rank, index = 0 }: StreamTrackCardProps) {
  const getRatingGradient = (rating: number) => {
    if (rating >= 9) return 'from-yellow-400 to-amber-500';
    if (rating >= 8) return 'from-green-400 to-emerald-500';
    if (rating >= 7) return 'from-blue-400 to-cyan-500';
    if (rating >= 5) return 'from-orange-400 to-red-500';
    return 'from-red-500 to-pink-600';
  };

  const getRatingColor = (rating: number) => {
    if (rating >= 9) return 'text-yellow-400';
    if (rating >= 8) return 'text-green-400';
    if (rating >= 7) return 'text-blue-400';
    if (rating >= 5) return 'text-orange-400';
    return 'text-red-400';
  };

  const getRatingTitle = (rating: number) => {
    if (rating >= 9.5) return 'Шедевр';
    if (rating >= 9) return 'Божественно';
    if (rating >= 8) return 'Отлично';
    if (rating >= 7) return 'Хорошо';
    if (rating >= 5) return 'Средне';
    return 'Слабо';
  };

  const hasDetailedRating = track.detailedRating;
  const displayRating = hasDetailedRating 
    ? (track.detailedRating!.vibe + track.detailedRating!.lyrics + track.detailedRating!.mixing) / 3
    : track.rating;

  return (
    <motion.div
      initial={{ opacity: 0, y: 20, scale: 0.95 }}
      animate={{ opacity: 1, y: 0, scale: 1 }}
      transition={{ 
        duration: 0.4, 
        delay: index * 0.1,
        type: "spring",
        stiffness: 100
      }}
      whileHover={{ 
        scale: 1.02,
        transition: { duration: 0.2 }
      }}
      className="group"
    >
      <Card className="border-border/30 bg-card/60 backdrop-blur-sm hover:shadow-xl hover:shadow-purple-500/10 transition-all duration-300 overflow-hidden relative">
        {/* Animated gradient border on hover */}
        <div className="absolute inset-0 bg-gradient-to-r from-purple-500/20 to-pink-500/20 opacity-0 group-hover:opacity-100 transition-opacity duration-300 -m-[1px] rounded-lg"></div>
        
        <div className="relative bg-card/60 rounded-lg">
          <CardHeader className="pb-3">
            <div className="flex items-start justify-between">
              <div className="flex items-center gap-3 min-w-0 flex-1">
                {rank && (
                  <motion.div
                    whileHover={{ rotate: 5 }}
                    className="flex-shrink-0 w-8 h-8 bg-gradient-to-br from-purple-500 to-pink-500 rounded-full flex items-center justify-center text-white text-sm font-bold shadow-lg"
                  >
                    {rank}
                  </motion.div>
                )}
                <motion.div
                  whileHover={{ scale: 1.1 }}
                  className={`flex-shrink-0 w-12 h-12 bg-gradient-to-br ${getRatingGradient(displayRating)} rounded-lg flex items-center justify-center shadow-lg relative`}
                >
                  <Music className="w-6 h-6 text-white" />
                  {displayRating >= 9.5 && (
                    <Crown className="w-3 h-3 text-yellow-200 absolute -top-1 -right-1" />
                  )}
                  {displayRating >= 9 && displayRating < 9.5 && (
                    <Trophy className="w-3 h-3 text-amber-200 absolute -top-1 -right-1" />
                  )}
                  {displayRating >= 8 && displayRating < 9 && (
                    <Star className="w-3 h-3 text-white absolute -top-1 -right-1" />
                  )}
                </motion.div>
                <div className="min-w-0 flex-1">
                  <h3 className="truncate text-foreground group-hover:text-purple-400 transition-colors font-medium">
                    {track.title}
                  </h3>
                  <p className="text-muted-foreground truncate text-sm">
                    {track.artist}
                  </p>
                  <div className="flex items-center gap-3 mt-2">
                    <div className="flex items-center gap-1 text-xs text-muted-foreground">
                      <Calendar className="w-3 h-3" />
                      {track.addedAt.toLocaleTimeString('ru-RU', { 
                        hour: '2-digit', 
                        minute: '2-digit' 
                      })}
                    </div>
                    {track.duration && (
                      <div className="flex items-center gap-1 text-xs text-muted-foreground">
                        <Clock className="w-3 h-3" />
                        {track.duration}
                      </div>
                    )}
                  </div>
                </div>
              </div>
              <div className="flex items-center gap-2">
                {track.url && (
                  <motion.a
                    whileHover={{ scale: 1.1 }}
                    whileTap={{ scale: 0.95 }}
                    href={track.url}
                    target="_blank"
                    rel="noopener noreferrer"
                    className="flex-shrink-0 p-2 hover:bg-accent rounded-md transition-colors group/link"
                  >
                    <ExternalLink className="w-4 h-4 group-hover/link:text-purple-400 transition-colors" />
                  </motion.a>
                )}
                <motion.div whileHover={{ scale: 1.1 }} whileTap={{ scale: 0.95 }}>
                  <Button
                    variant="outline"
                    size="sm"
                    onClick={() => onEditRating(track)}
                    className="border-border/50 bg-background/50 hover:bg-purple-500/10 hover:border-purple-500/50 transition-all duration-200"
                  >
                    <Edit3 className="w-3 h-3 mr-1" />
                    Оценить
                  </Button>
                </motion.div>
              </div>
            </div>
          </CardHeader>
          
          <CardContent className="pt-0">
            <div className="space-y-4">
              {track.genre && (
                <motion.div
                  initial={{ scale: 0 }}
                  animate={{ scale: 1 }}
                  transition={{ delay: 0.2 + index * 0.1 }}
                >
                  <Badge 
                    variant="secondary" 
                    className="text-xs bg-purple-500/10 text-purple-300 border-purple-500/20 hover:bg-purple-500/20 transition-colors"
                  >
                    {track.genre}
                  </Badge>
                </motion.div>
              )}
              
              {/* Rating Display */}
              <motion.div
                initial={{ opacity: 0 }}
                animate={{ opacity: 1 }}
                transition={{ delay: 0.3 + index * 0.1 }}
                className="space-y-3"
              >
                <div className="flex items-center justify-between">
                  <span className="text-sm text-muted-foreground">
                    {hasDetailedRating ? 'Общая оценка:' : 'Оценка:'}
                  </span>
                  <div className="flex items-center gap-2">
                    <span className={`text-2xl font-bold ${getRatingColor(displayRating)}`}>
                      {displayRating.toFixed(1)}
                    </span>
                    <span className="text-xs text-muted-foreground">/ 10</span>
                  </div>
                </div>

                <div className="flex items-center justify-between">
                  <Badge 
                    variant="outline" 
                    className={`text-xs bg-gradient-to-r ${getRatingGradient(displayRating)} text-white border-0`}
                  >
                    {getRatingTitle(displayRating)}
                  </Badge>
                  {hasDetailedRating && (
                    <span className="text-xs text-muted-foreground">
                      Детальная оценка
                    </span>
                  )}
                </div>

                {/* Detailed ratings preview */}
                {hasDetailedRating && (
                  <motion.div
                    initial={{ height: 0, opacity: 0 }}
                    animate={{ height: 'auto', opacity: 1 }}
                    transition={{ delay: 0.4 + index * 0.1 }}
                    className="grid grid-cols-3 gap-2 text-xs"
                  >
                    <div className="text-center">
                      <div className="text-muted-foreground">Вайб</div>
                      <div className={`font-bold ${getRatingColor(track.detailedRating!.vibe)}`}>
                        {track.detailedRating!.vibe.toFixed(1)}
                      </div>
                    </div>
                    <div className="text-center">
                      <div className="text-muted-foreground">Текст</div>
                      <div className={`font-bold ${getRatingColor(track.detailedRating!.lyrics)}`}>
                        {track.detailedRating!.lyrics.toFixed(1)}
                      </div>
                    </div>
                    <div className="text-center">
                      <div className="text-muted-foreground">Сведение</div>
                      <div className={`font-bold ${getRatingColor(track.detailedRating!.mixing)}`}>
                        {track.detailedRating!.mixing.toFixed(1)}
                      </div>
                    </div>
                  </motion.div>
                )}
              </motion.div>
            </div>
          </CardContent>
        </div>
      </Card>
    </motion.div>
  );
}