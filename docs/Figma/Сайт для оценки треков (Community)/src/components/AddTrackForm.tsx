import React from 'react';
import { Button } from './ui/button';
import { Input } from './ui/input';
import { Label } from './ui/label';
import { Card, CardContent, CardHeader, CardTitle } from './ui/card';
import { Plus } from 'lucide-react';

interface AddTrackFormProps {
  onAddTrack: (track: {
    title: string;
    artist: string;
    url?: string;
    genre?: string;
  }) => void;
}

export function AddTrackForm({ onAddTrack }: AddTrackFormProps) {
  const [title, setTitle] = React.useState('');
  const [artist, setArtist] = React.useState('');
  const [url, setUrl] = React.useState('');
  const [genre, setGenre] = React.useState('');

  const handleSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    if (title.trim() && artist.trim()) {
      onAddTrack({
        title: title.trim(),
        artist: artist.trim(),
        url: url.trim() || undefined,
        genre: genre.trim() || undefined,
      });
      setTitle('');
      setArtist('');
      setUrl('');
      setGenre('');
    }
  };

  return (
    <Card>
      <CardHeader>
        <CardTitle className="flex items-center gap-2">
          <Plus className="w-5 h-5" />
          Добавить новый трек
        </CardTitle>
      </CardHeader>
      <CardContent>
        <form onSubmit={handleSubmit} className="space-y-4">
          <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div className="space-y-2">
              <Label htmlFor="title">Название трека *</Label>
              <Input
                id="title"
                type="text"
                value={title}
                onChange={(e) => setTitle(e.target.value)}
                placeholder="Введите название трека"
                required
              />
            </div>
            <div className="space-y-2">
              <Label htmlFor="artist">Исполнитель *</Label>
              <Input
                id="artist"
                type="text"
                value={artist}
                onChange={(e) => setArtist(e.target.value)}
                placeholder="Введите имя исполнителя"
                required
              />
            </div>
            <div className="space-y-2">
              <Label htmlFor="genre">Жанр</Label>
              <Input
                id="genre"
                type="text"
                value={genre}
                onChange={(e) => setGenre(e.target.value)}
                placeholder="Введите жанр"
              />
            </div>
            <div className="space-y-2">
              <Label htmlFor="url">Ссылка на трек</Label>
              <Input
                id="url"
                type="url"
                value={url}
                onChange={(e) => setUrl(e.target.value)}
                placeholder="https://..."
              />
            </div>
          </div>
          <Button type="submit" className="w-full">
            Добавить трек
          </Button>
        </form>
      </CardContent>
    </Card>
  );
}