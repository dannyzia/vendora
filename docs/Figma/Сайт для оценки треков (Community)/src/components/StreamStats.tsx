import React from 'react';
import { Card, CardContent } from './ui/card';
import { Button } from './ui/button';
import { Music, TrendingUp, BarChart3, Award, Clock, Calendar, Trash2, Crown } from 'lucide-react';
import { StreamTrack } from './StreamTrackCard';
import { motion } from 'motion/react';

interface StreamStatsProps {
  tracks: StreamTrack[];
  onClearTop?: () => void;
}

export function StreamStats({ tracks, onClearTop }: StreamStatsProps) {
  const stats = React.useMemo(() => {
    if (tracks.length === 0) {
      return {
        totalTracks: 0,
        averageRating: 0,
        topTrack: null,
        sessionDuration: '0:00',
        highestRating: 0,
        lowestRating: 0
      };
    }

    const ratingsWithDetails = tracks.map(track => {
      if (track.detailedRating) {
        return (track.detailedRating.vibe + track.detailedRating.lyrics + track.detailedRating.mixing) / 3;
      }
      return track.rating;
    });

    const averageRating = ratingsWithDetails.reduce((sum, rating) => sum + rating, 0) / ratingsWithDetails.length;
    const topTrack = tracks.reduce((top, track) => {
      const topRating = top.detailedRating 
        ? (top.detailedRating.vibe + top.detailedRating.lyrics + top.detailedRating.mixing) / 3
        : top.rating;
      const currentRating = track.detailedRating
        ? (track.detailedRating.vibe + track.detailedRating.lyrics + track.detailedRating.mixing) / 3
        : track.rating;
      return currentRating > topRating ? track : top;
    });

    const highestRating = Math.max(...ratingsWithDetails);
    const lowestRating = Math.min(...ratingsWithDetails);

    // Вычисляем продолжительность сессии
    const firstTrack = tracks[tracks.length - 1];
    const lastTrack = tracks[0];
    const sessionMs = lastTrack.addedAt.getTime() - firstTrack.addedAt.getTime();
    const sessionMinutes = Math.floor(sessionMs / 60000);
    const sessionHours = Math.floor(sessionMinutes / 60);
    const sessionDuration = sessionHours > 0 
      ? `${sessionHours}:${(sessionMinutes % 60).toString().padStart(2, '0')}`
      : `${sessionMinutes}:00`;

    return {
      totalTracks: tracks.length,
      averageRating: Math.round(averageRating * 10) / 10,
      topTrack,
      sessionDuration,
      highestRating,
      lowestRating
    };
  }, [tracks]);

  const getAverageColor = (rating: number) => {
    if (rating >= 9) return 'from-yellow-400 to-amber-500';
    if (rating >= 7) return 'from-green-400 to-emerald-500';
    if (rating >= 5) return 'from-blue-400 to-cyan-500';
    return 'from-red-400 to-pink-500';
  };

  const getAverageTextColor = (rating: number) => {
    if (rating >= 9) return 'text-yellow-400';
    if (rating >= 7) return 'text-green-400';
    if (rating >= 5) return 'text-blue-400';
    return 'text-red-400';
  };

  const StatCard = ({ 
    icon: Icon, 
    title, 
    value, 
    subtitle, 
    gradient,
    iconColor,
    index = 0
  }: {
    icon: any;
    title: string;
    value: string | number;
    subtitle?: string;
    gradient: string;
    iconColor: string;
    index?: number;
  }) => (
    <motion.div
      initial={{ opacity: 0, y: 20, scale: 0.9 }}
      animate={{ opacity: 1, y: 0, scale: 1 }}
      transition={{ 
        duration: 0.4, 
        delay: index * 0.1,
        type: "spring",
        stiffness: 100
      }}
      whileHover={{ 
        scale: 1.05,
        transition: { duration: 0.2 }
      }}
    >
      <Card className="border-border/30 bg-card/60 backdrop-blur-sm hover:shadow-lg hover:shadow-purple-500/10 transition-all duration-300 group">
        <CardContent className="p-4">
          <div className="flex items-center gap-3">
            <motion.div
              whileHover={{ rotate: 5 }}
              className={`w-10 h-10 bg-gradient-to-br ${gradient} rounded-lg flex items-center justify-center shadow-lg group-hover:shadow-xl transition-shadow duration-300`}
            >
              <Icon className={`w-5 h-5 ${iconColor}`} />
            </motion.div>
            <div className="flex-1 min-w-0">
              <p className="text-sm text-muted-foreground truncate">{title}</p>
              <p className="text-xl font-bold text-foreground group-hover:text-purple-400 transition-colors">
                {value}
              </p>
              {subtitle && (
                <p className="text-xs text-muted-foreground truncate">{subtitle}</p>
              )}
            </div>
          </div>
        </CardContent>
      </Card>
    </motion.div>
  );

  return (
    <div className="space-y-4">
      {/* Clear button */}
      {tracks.length > 0 && onClearTop && (
        <motion.div
          initial={{ opacity: 0, scale: 0.9 }}
          animate={{ opacity: 1, scale: 1 }}
          transition={{ duration: 0.3 }}
          className="flex justify-end"
        >
          <Button
            variant="outline"
            size="sm"
            onClick={onClearTop}
            className="border-red-500/50 text-red-400 hover:bg-red-500/10 hover:border-red-500 transition-all duration-200"
          >
            <Trash2 className="w-4 h-4 mr-2" />
            Очистить топ
          </Button>
        </motion.div>
      )}

      <div className="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-6 gap-4">
        <StatCard
          icon={Music}
          title="Треков оценено"
          value={stats.totalTracks}
          gradient="from-blue-500 to-cyan-500"
          iconColor="text-white"
          index={0}
        />
        
        <StatCard
          icon={BarChart3}
          title="Средний балл"
          value={stats.averageRating || 'N/A'}
          subtitle={stats.averageRating >= 9 ? '🔥 Огонь!' : stats.averageRating >= 7 ? '✨ Отлично!' : stats.averageRating >= 5 ? '👌 Хорошо' : '🤔 Так себе'}
          gradient={getAverageColor(stats.averageRating)}
          iconColor="text-white"
          index={1}
        />
        
        <StatCard
          icon={Award}
          title="Топ трек"
          value={stats.topTrack ? (
            stats.topTrack.detailedRating 
              ? ((stats.topTrack.detailedRating.vibe + stats.topTrack.detailedRating.lyrics + stats.topTrack.detailedRating.mixing) / 3).toFixed(1)
              : stats.topTrack.rating
          ) : 'N/A'}
          subtitle={stats.topTrack?.title}
          gradient="from-yellow-500 to-orange-500"
          iconColor="text-white"
          index={2}
        />
        
        <StatCard
          icon={TrendingUp}
          title="Максимум"
          value={stats.highestRating ? stats.highestRating.toFixed(1) : 'N/A'}
          subtitle={stats.highestRating >= 9.5 ? '👑 Гений' : 'высшая оценка'}
          gradient="from-green-500 to-emerald-500"
          iconColor="text-white"
          index={3}
        />
        
        <StatCard
          icon={Clock}
          title="Сессия"
          value={stats.sessionDuration}
          subtitle="продолжительность"
          gradient="from-indigo-500 to-purple-500"
          iconColor="text-white"
          index={4}
        />
        
        <StatCard
          icon={Calendar}
          title="Последний"
          value={tracks.length > 0 ? tracks[0].addedAt.toLocaleTimeString('ru-RU', { hour: '2-digit', minute: '2-digit' }) : 'N/A'}
          subtitle="время добавления"
          gradient="from-pink-500 to-rose-500"
          iconColor="text-white"
          index={5}
        />
      </div>
    </div>
  );
}